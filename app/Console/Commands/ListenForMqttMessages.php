<?php

namespace App\Console\Commands;

use App\Enums\MessageTypeEnum;
use App\Enums\RejectionReasonEnum;
use App\Mqtt\IncomingMessageParser;
use App\Mqtt\IngestClientFactory;
use App\Mqtt\KnownDevicesInterface;
use App\Mqtt\RejectedMessage;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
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
 * Each message is stamped with its received time, then checked by IncomingMessageParser
 * (known device, valid payload). Rejected messages are logged and dropped. Batching
 * accepted messages into queued jobs comes next.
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

    private IncomingMessageParser $parser;

    private float $statsWindowStartedAt;

    public function handle(IngestClientFactory $clientFactory, KnownDevicesInterface $knownDevices, IncomingMessageParser $parser): int
    {
        $this->parser = $parser;

        $worker = filter_var($this->option('worker'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($worker === false) {
            $this->fail('--worker must be a whole number of 1 or more.');
        }

        $clientId = "ingest-{$worker}";

        // Loaded before connecting: without it every message would be rejected as an unknown device.
        try {
            $deviceCount = $knownDevices->refresh();
        } catch (Throwable $exception) {
            $this->log()->error('Could not load the known devices.', ['error' => $exception->getMessage()]);

            $this->fail("Could not load the known devices: {$exception->getMessage()}");
        }

        $this->log()->info('Loaded the known devices.', ['count' => $deviceCount]);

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

        $this->resetStats();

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
            $this->refreshKnownDevicesIfDue($knownDevices);
            $this->writeStatsIfDue();
        });

        $this->trap([SIGINT, SIGTERM], function (int $signal) use ($client, $clientId) {
            $this->log()->info('Stopping on signal.', ['client_id' => $clientId, 'signal' => $signal]);
            $client->interrupt();
        });

        $this->info("Listening as {$clientId}. Press Ctrl+C to stop.");

        try {
            $client->loop();
        } catch (MqttClientException $exception) {
            $this->writeStats();
            $this->log()->error(
                'The MQTT loop stopped with an error.',
                ['client_id' => $clientId, 'error' => $exception->getMessage()]
            );

            return self::FAILURE;
        }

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
     * Hand-off point for the ingest pipeline. For now an accepted message is only
     * logged at debug; batching it into a queued job is the next step.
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

        if (! $result->shouldStore) {
            // Not stored, but kept so the clock-skew check can still see it.
            $this->logRejection(RejectionReasonEnum::TooFarInFuture, "ts is {$result->occurredAt->toIso8601ZuluString()}", $topic, $message);
        }

        $this->log()->debug('Message accepted.', [
            'type' => $result->type->value,
            'device' => $result->deviceIdentifier,
            'occurred_at' => $result->occurredAt->toIso8601ZuluString(),
            'received_at' => $receivedAt->toIso8601ZuluString('millisecond'),
            'values' => $result->values,
        ]);
    }

    private function logRejection(RejectionReasonEnum $reason, string $detail, string $topic, string $message): void
    {
        $this->rejectedCounts[$reason->value] = ($this->rejectedCounts[$reason->value] ?? 0) + 1;

        $this->log()->warning('Message rejected.', [
            'reason' => $reason->value,
            'detail' => $detail,
            'topic' => $topic,
            // Payloads over the size limit are cut short so one bad device can't flood the log.
            'payload' => Str::limit($message, IncomingMessageParser::MAX_PAYLOAD_BYTES),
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
        $this->log()->info('Messages received.', [
            'seconds' => (int) round(microtime(true) - $this->statsWindowStartedAt),
            'counts' => $this->receivedCounts,
            'rejected' => $this->rejectedCounts,
        ]);

        $this->resetStats();
    }

    private function resetStats(): void
    {
        $this->receivedCounts = array_fill_keys(array_column(MessageTypeEnum::cases(), 'value'), 0);
        $this->rejectedCounts = [];
        $this->statsWindowStartedAt = microtime(true);
    }

    private function log(): LoggerInterface
    {
        return Log::channel('mqtt');
    }
}
