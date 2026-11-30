<?php

namespace App\Console\Commands\Mqtt;

use App\Enums\MessageTypeEnum;
use App\Enums\RejectionReasonEnum;
use App\Jobs\IngestMessages;
use App\Mqtt\IngestClientFactory;
use App\Mqtt\KnownDevices\KnownDevicesInterface;
use App\Mqtt\MessageBuffer;
use App\Mqtt\MessageParser\IncomingMessage;
use App\Mqtt\MessageParser\IncomingMessageParserInterface;
use App\Mqtt\MessageParser\RejectedMessage;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpMqtt\Client\Contracts\MqttClient;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\MqttClient as Client;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The MQTT ingest loop.
 *
 * Joins the shared subscription group `ingest` for the four device message types, so the broker spreads messages across
 * every running listener. Run one per worker number: `mqtt:listen --worker=1`, `mqtt:listen --worker=2`, ...
 *
 * Each message is stamped with its received time, then checked by the message parser
 * (known device, valid payload). Rejected messages are logged and dropped. Accepted
 * messages are buffered per type and sent to the queue in batches, one job per type
 * (see MessageBuffer for when a batch is due).
 */
#[Signature('mqtt:listen
    {
        --worker=1 : Listener number. The MQTT client ID becomes ingest-{worker}, so every running listener needs its
        own number
    }')]

#[Description('Listen for device messages over MQTT and hand them to the ingest pipeline')]

class ListenForMqttMessages extends Command
{
    /**
     * The shared subscription group. Every listener joins the same group.
     */
    public const string SHARE_GROUP = 'ingest';

    /**
     * How often message counts are written to the mqtt log.
     */
    private const int STATS_INTERVAL_SECONDS = 60;

    /**
     * After a failed dispatch (Redis down), wait this long before trying again, so the log
     * gets one error a second instead of one on every loop tick.
     */
    private const int DISPATCH_RETRY_SECONDS = 1;

    /**
     * Longest payload written to the log with a rejection. Real payloads are around 90 bytes.
     */
    private const int LOGGED_PAYLOAD_BYTES = 1024;

    /**
     * Messages received per type since the last stats line, accepted or not.
     *
     * @var array<string, int>
     */
    private array $receivedCounts = [];

    /**
     * Messages rejected per reason since the last stats line.
     *
     * @var array<string, int>
     */
    private array $rejectedCounts = [];

    /**
     * Batches dispatched per type since the last stats line.
     *
     * @var array<string, int>
     */
    private array $dispatchedCounts = [];

    /**
     * Messages dropped because the buffer was full, since the last stats line.
     */
    private int $droppedCount = 0;

    private IncomingMessageParserInterface $parser;

    private MessageBuffer $buffer;

    private ?CarbonImmutable $retryDispatchAt = null;

    private float $statsWindowStartedAt;

    public function handle(IngestClientFactory $clientFactory, KnownDevicesInterface $knownDevices, IncomingMessageParserInterface $parser): int
    {
        $this->parser = $parser;
        $this->buffer = new MessageBuffer;

        $clientId = "ingest-{$this->workerNumber()}";

        // Loaded before connecting: without it every message would be rejected as an unknown device.
        $this->loadKnownDevices($knownDevices);

        $client = $this->connect($clientFactory, $clientId);

        $this->resetStats();
        $this->registerHandlers($client, $knownDevices);
        $this->stopOnSignal($client, $clientId);

        $this->info("Listening as {$clientId}. Press Ctrl+C to stop.");

        return $this->listen($client, $clientId);
    }

    /**
     * The --worker option, which must be a whole number of 1 or more.
     */
    private function workerNumber(): int
    {
        $worker = filter_var($this->option('worker'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($worker === false) {
            $this->fail('--worker must be a whole number of 1 or more.');
        }

        return $worker;
    }

    private function loadKnownDevices(KnownDevicesInterface $knownDevices): void
    {
        try {
            $deviceCount = $knownDevices->refresh();
        } catch (Throwable $exception) {
            $this->log()->error('Could not load the known devices.', ['error' => $exception->getMessage()]);

            $this->fail("Could not load the known devices: {$exception->getMessage()}");
        }

        $this->log()->info('Loaded the known devices.', ['count' => $deviceCount]);
    }

    private function connect(IngestClientFactory $clientFactory, string $clientId): MqttClient
    {
        try {
            $client = $clientFactory->make($clientId);
        } catch (MqttClientException $exception) {
            $this->log()->error(
                'Could not connect to the MQTT broker.',
                ['client_id' => $clientId, 'error' => $exception->getMessage()]
            );

            $this->fail("Could not connect to the MQTT broker: {$exception->getMessage()}");
        }

        $this->log()->info('Connected to the MQTT broker.', ['client_id' => $clientId]);

        return $client;
    }

    /**
     * What runs for each message, and on every tick of the loop.
     */
    private function registerHandlers(MqttClient $client, KnownDevicesInterface $knownDevices): void
    {
        // Every incoming message goes through this one handler, not per-subscription callbacks.
        // php-mqtt only records a subscription once the broker's SUBACK arrives, but with a
        // persistent session the broker sends held messages straight after connecting, before
        // the SUBACKs. Those would be acknowledged and then dropped with no subscriber. This
        // handler runs for every message, so they're kept.
        $client->registerMessageReceivedEventHandler(function (MqttClient $client, string $topic, string $message) {
            // Stamped first, before any other work, so delivery latency measures the network only.
            $receivedAt = CarbonImmutable::now();

            $this->handleMessage($topic, $message, $receivedAt);
        });

        $this->subscribe($client);

        $client->registerLoopEventHandler(function () use ($knownDevices) {
            $this->dispatchDueBatches();
            $this->refreshKnownDevicesIfDue($knownDevices);
            $this->writeStatsIfDue();
        });
    }

    /**
     * On Ctrl+C or `OS stop`, ends the loop so listen() can shut down cleanly.
     */
    private function stopOnSignal(MqttClient $client, string $clientId): void
    {
        $this->trap([SIGINT, SIGTERM], function (int $signal) use ($client, $clientId) {
            $this->log()->info('Stopping on signal.', ['client_id' => $clientId, 'signal' => $signal]);
            $client->interrupt();
        });
    }

    /**
     * Runs the loop until it is stopped or fails. Either way, messages still buffered are
     * sent first, or they would be lost.
     */
    private function listen(MqttClient $client, string $clientId): int
    {
        try {
            $client->loop();
        } catch (MqttClientException $exception) {
            $this->dispatchEverything();
            $this->writeStats();
            $this->log()->error(
                'The MQTT loop stopped with an error.',
                ['client_id' => $clientId, 'error' => $exception->getMessage()]
            );

            return self::FAILURE;
        }

        $this->dispatchEverything();
        $this->writeStats();
        $client->disconnect();
        $this->log()->info('Disconnected from the MQTT broker.', ['client_id' => $clientId]);

        return self::SUCCESS;
    }

    /**
     * The topic filter for one message type, e.g. `$share/ingest/weather/v1/devices/+/readings`.
     */
    public static function sharedTopicFilter(MessageTypeEnum $messageType): string
    {
        return '$share/'.self::SHARE_GROUP."/weather/v1/devices/+/{$messageType->value}";
    }

    private function subscribe(MqttClient $client): void
    {
        foreach (MessageTypeEnum::cases() as $messageType) {
            $topicFilter = self::sharedTopicFilter($messageType);

            // No callback: messages are handled by the message-received handler registered in handle().
            $client->subscribe($topicFilter, null, Client::QOS_AT_LEAST_ONCE);

            $this->log()->info('Subscribed.', ['topic_filter' => $topicFilter]);
        }
    }

    /**
     * Parses one message and buffers it if accepted. Jobs are dispatched from the loop handler, not here.
     */
    private function handleMessage(string $topic, string $message, CarbonImmutable $receivedAt): void
    {
        $messageType = MessageTypeEnum::tryFrom(Str::afterLast($topic, '/'));

        // A topic with an unknown type is still counted, as an invalid_topic rejection below.
        if ($messageType !== null) {
            $this->receivedCounts[$messageType->value]++;
        }

        $result = $this->parser->parse($topic, $message, $receivedAt);

        if ($result instanceof RejectedMessage) {
            $this->logRejection($result->reason, $result->detail, $topic, $message);

            return;
        }

        $this->log()->debug('Message accepted.', [
            'type' => $result->type->value,
            'device' => $result->deviceIdentifier,
            'occurred_at' => $result->occurredAt->toIso8601ZuluString(),
            'received_at' => $receivedAt->toIso8601ZuluString('millisecond'),
            'values' => $result->values,
        ]);

        if (! $this->buffer->add($result)) {
            $this->droppedCount++;
        }
    }

    /**
     * Dispatches one job for each type that has a batch ready.
     *
     * @return bool False if a dispatch failed. The batch stays buffered and is retried later.
     */
    private function dispatchDueBatches(bool $all = false): bool
    {
        if ($this->retryDispatchAt?->isFuture()) {
            return false;
        }

        foreach ($this->buffer->dueTypes($all) as $messageType) {
            $batch = $this->buffer->nextBatch($messageType);

            try {
                Bus::dispatch($this->jobFor($messageType, $batch));
            } catch (Throwable $exception) {
                $this->retryDispatchAt = CarbonImmutable::now()->addSeconds(self::DISPATCH_RETRY_SECONDS);

                $this->log()->error('Could not dispatch a batch; keeping it buffered.', [
                    'type' => $messageType->value,
                    'buffered' => $this->buffer->count(),
                    'error' => $exception->getMessage(),
                ]);

                return false;
            }

            $this->buffer->remove($messageType, count($batch));
            $this->dispatchedCounts[$messageType->value]++;
        }

        $this->retryDispatchAt = null;

        return true;
    }

    /**
     * Used on shutdown. Sends every buffered message, in as many batches as it takes. It
     * gives up if a dispatch fails, because the queue is down and waiting won't help.
     */
    private function dispatchEverything(): void
    {
        $this->retryDispatchAt = null;

        while ($this->buffer->count() > 0 && $this->dispatchDueBatches(all: true)) {
            // Each pass sends up to one batch per type.
        }

        if ($this->buffer->count() > 0) {
            $this->log()->critical('Stopped with messages still buffered; they are lost.', ['count' => $this->buffer->count()]);
        }
    }

    /**
     * @param  list<IncomingMessage>  $batch
     */
    private function jobFor(MessageTypeEnum $messageType, array $batch): ShouldQueue
    {
        return new IngestMessages($messageType, $batch);
    }

    private function logRejection(RejectionReasonEnum $reason, string $detail, string $topic, string $message): void
    {
        $this->rejectedCounts[$reason->value] = ($this->rejectedCounts[$reason->value] ?? 0) + 1;

        $this->log()->warning('Message rejected.', [
            'reason' => $reason->value,
            'detail' => $detail,
            'topic' => $topic,
            // Cut short so one device sending huge payloads can't flood the log.
            'payload' => Str::limit($message, self::LOGGED_PAYLOAD_BYTES),
        ]);
    }

    /**
     * Picks up devices added or removed since the last load. If the database is
     * unreachable, the listener keeps the map it has rather than stopping.
     */
    private function refreshKnownDevicesIfDue(KnownDevicesInterface $knownDevices): void
    {
        try {
            $deviceCount = $knownDevices->refreshIfDue();
        } catch (Throwable $exception) {
            $this->log()->error('Could not refresh the known devices; keeping the current list.', [
                'count' => $knownDevices->count(),
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        if ($deviceCount !== null) {
            $this->log()->debug('Refreshed the known devices.', ['count' => $deviceCount]);
        }
    }

    private function writeStatsIfDue(): void
    {
        if (microtime(true) - $this->statsWindowStartedAt >= self::STATS_INTERVAL_SECONDS) {
            $this->writeStats();
        }
    }

    private function writeStats(): void
    {
        // Critical when messages were dropped: that only happens if the queue has been down for a while.
        $this->log()->log($this->droppedCount > 0 ? 'critical' : 'info', 'Messages received.', [
            'seconds' => (int) round(microtime(true) - $this->statsWindowStartedAt),
            'counts' => $this->receivedCounts,
            'rejected' => $this->rejectedCounts,
            'batches_dispatched' => $this->dispatchedCounts,
            'buffered' => $this->buffer->count(),
            'dropped' => $this->droppedCount,
        ]);

        $this->resetStats();
    }

    private function resetStats(): void
    {
        $this->receivedCounts = array_fill_keys(array_column(MessageTypeEnum::cases(), 'value'), 0);
        $this->rejectedCounts = [];
        $this->dispatchedCounts = array_fill_keys(array_column(MessageTypeEnum::cases(), 'value'), 0);
        $this->droppedCount = 0;
        $this->statsWindowStartedAt = microtime(true);
    }

    private function log(): LoggerInterface
    {
        return Log::channel('mqtt');
    }
}
