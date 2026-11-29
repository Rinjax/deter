<?php

use App\Console\Commands\Mqtt\ListenForMqttMessages;
use App\Enums\MessageTypeEnum;
use App\Jobs\IngestMessages;
use App\Models\Device;
use App\Mqtt\IngestClientFactory;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\Contracts\MqttClient;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;
use Psr\Log\LoggerInterface;

test('connects as ingest-{worker} and joins the shared group for all four message types at QoS 1', function () {
    $client = Mockery::mock(MqttClient::class);
    $subscribedTopicFilters = [];

    $client->shouldReceive('subscribe')
        ->times(4)
        ->withArgs(function (string $topicFilter, ?callable $callback, int $qualityOfService) use (&$subscribedTopicFilters) {
            $subscribedTopicFilters[] = $topicFilter;

            return $callback === null && $qualityOfService === 1;
        });
    $client->shouldReceive('registerMessageReceivedEventHandler')->once();
    $client->shouldReceive('registerLoopEventHandler')->once();
    $client->shouldReceive('loop')->once();
    $client->shouldReceive('disconnect')->once();

    $factory = Mockery::mock(IngestClientFactory::class);
    $factory->shouldReceive('make')->once()->with('ingest-2')->andReturn($client);
    $this->instance(IngestClientFactory::class, $factory);

    $this->artisan('mqtt:listen', ['--worker' => 2])->assertSuccessful();

    expect($subscribedTopicFilters)->toBe([
        '$share/ingest/weather/v1/devices/+/readings',
        '$share/ingest/weather/v1/devices/+/status',
        '$share/ingest/weather/v1/devices/+/health',
        '$share/ingest/weather/v1/devices/+/errors',
    ]);
});

test('rejects a worker number below 1 without connecting', function (string $worker) {
    $factory = Mockery::mock(IngestClientFactory::class);
    $factory->shouldNotReceive('make');
    $this->instance(IngestClientFactory::class, $factory);

    $this->artisan('mqtt:listen', ['--worker' => $worker])->assertFailed();
})->with(['0', '-1', 'abc']);

test('fails cleanly when the broker is unreachable', function () {
    $factory = Mockery::mock(IngestClientFactory::class);
    $factory->shouldReceive('make')->andThrow(new ConnectingToBrokerFailedException(0, 'Connection refused'));
    $this->instance(IngestClientFactory::class, $factory);

    $this->artisan('mqtt:listen')->assertFailed();
});

test('builds shared topic filters from the message type', function () {
    expect(ListenForMqttMessages::sharedTopicFilter(MessageTypeEnum::Health))->toBe('$share/ingest/weather/v1/devices/+/health');
});

test('parses each delivered message and logs the rejected ones with their reason', function () {
    // Tests run the queue synchronously, so without this the job would run too.
    Bus::fake();
    Device::factory()->create(['device_id' => 'ws-00042']);

    $logger = Mockery::spy(LoggerInterface::class);
    Log::shouldReceive('channel')->with('mqtt')->andReturn($logger);

    $client = Mockery::mock(MqttClient::class);
    $handleMessage = null;

    $client->shouldReceive('registerMessageReceivedEventHandler')->andReturnUsing(function (Closure $handler) use (&$handleMessage, $client) {
        $handleMessage = $handler;

        return $client;
    });
    $client->shouldReceive('subscribe');
    $client->shouldReceive('registerLoopEventHandler');
    $client->shouldReceive('disconnect');
    // Stands in for the broker: deliver one good and one bad reading, then return as if interrupted.
    $client->shouldReceive('loop')->andReturnUsing(function () use (&$handleMessage, $client) {
        $payload = json_encode(['ts' => now()->getTimestamp(), 'temp_c' => 21.4]);
        $handleMessage($client, 'weather/v1/devices/ws-00042/readings', $payload, 1, false);
        $handleMessage($client, 'weather/v1/devices/ws-99999/readings', $payload, 1, false);
    });

    $factory = Mockery::mock(IngestClientFactory::class);
    $factory->shouldReceive('make')->andReturn($client);
    $this->instance(IngestClientFactory::class, $factory);

    $this->artisan('mqtt:listen')->assertSuccessful();

    $logger->shouldHaveReceived('debug')->with('Message accepted.', Mockery::on(fn (array $context) => $context['device'] === 'ws-00042'))->once();
    $logger->shouldHaveReceived('warning')->with('Message rejected.', Mockery::on(
        fn (array $context) => $context['reason'] === 'unknown_device' && $context['topic'] === 'weather/v1/devices/ws-99999/readings'
    ))->once();
    $logger->shouldHaveReceived('log')->with('info', 'Messages received.', Mockery::on(
        fn (array $context) => $context['counts']['readings'] === 2 && $context['rejected'] === ['unknown_device' => 1]
    ))->once();
});

/**
 * A fake client whose loop() runs $deliver with a function that delivers a message,
 * and a function that runs one loop tick. Then it returns as if interrupted.
 */
function fakeClientDelivering(Closure $deliver): MqttClient
{
    $client = Mockery::mock(MqttClient::class);
    $handleMessage = null;
    $loopTick = null;

    $client->shouldReceive('registerMessageReceivedEventHandler')->andReturnUsing(function (Closure $handler) use (&$handleMessage, $client) {
        $handleMessage = $handler;

        return $client;
    });
    $client->shouldReceive('registerLoopEventHandler')->andReturnUsing(function (Closure $handler) use (&$loopTick, $client) {
        $loopTick = $handler;

        return $client;
    });
    $client->shouldReceive('subscribe');
    $client->shouldReceive('disconnect');
    $client->shouldReceive('loop')->andReturnUsing(function () use (&$handleMessage, &$loopTick, $client, $deliver) {
        $deliver(
            fn (string $deviceId, string $type, array $payload) => $handleMessage($client, "weather/v1/devices/{$deviceId}/{$type}", json_encode($payload), 1, false),
            fn () => $loopTick($client, 0.0),
        );
    });

    $factory = Mockery::mock(IngestClientFactory::class);
    $factory->shouldReceive('make')->andReturn($client);
    app()->instance(IngestClientFactory::class, $factory);

    return $client;
}

test('dispatches one job per type once the oldest message has waited a second', function () {
    Bus::fake();
    $this->freezeTime();
    Device::factory()->create(['device_id' => 'ws-00042']);

    fakeClientDelivering(function (Closure $deliver, Closure $tick) {
        $deliver('ws-00042', 'readings', ['ts' => now()->getTimestamp(), 'temp_c' => 21.4]);
        $deliver('ws-00042', 'readings', ['ts' => now()->getTimestamp(), 'temp_c' => 21.5]);
        $deliver('ws-00042', 'health', ['ts' => now()->getTimestamp(), 'batt_pct' => 80]);
        $tick();

        Bus::assertNothingDispatched();

        $this->travel(1)->seconds();
        $tick();
    });

    $this->artisan('mqtt:listen')->assertSuccessful();

    Bus::assertDispatchedTimes(IngestMessages::class, 2);
    Bus::assertDispatched(IngestMessages::class, fn (IngestMessages $job) => $job->type === MessageTypeEnum::Readings
        && count($job->messages) === 2
        && $job->messages[0]->values['temperature_celsius'] === 21.4);
    Bus::assertDispatched(IngestMessages::class, fn (IngestMessages $job) => $job->type === MessageTypeEnum::Health);
});

test('sends whatever is still buffered when it stops', function () {
    Bus::fake();
    Device::factory()->create(['device_id' => 'ws-00042']);

    fakeClientDelivering(function (Closure $deliver) {
        $deliver('ws-00042', 'readings', ['ts' => now()->getTimestamp(), 'temp_c' => 21.4]);
    });

    $this->artisan('mqtt:listen')->assertSuccessful();

    Bus::assertDispatched(IngestMessages::class, fn (IngestMessages $job) => $job->type === MessageTypeEnum::Readings);
});

test('keeps a batch buffered when dispatching fails and retries it later', function () {
    $this->freezeTime();
    Device::factory()->create(['device_id' => 'ws-00042']);
    $logger = Mockery::spy(LoggerInterface::class);
    Log::shouldReceive('channel')->with('mqtt')->andReturn($logger);

    $dispatched = [];
    Bus::shouldReceive('dispatch')->andReturnUsing(function (object $job) use (&$dispatched) {
        if ($dispatched === []) {
            $dispatched[] = 'failed';

            throw new RuntimeException('Connection refused');
        }

        $dispatched[] = $job;
    });

    fakeClientDelivering(function (Closure $deliver, Closure $tick) {
        $deliver('ws-00042', 'readings', ['ts' => now()->getTimestamp(), 'temp_c' => 21.4]);
        $this->travel(1)->seconds();
        $tick(); // fails, stays buffered
        $tick(); // within the retry wait: not tried again
        $this->travel(1)->seconds();
        $tick(); // succeeds
    });

    $this->artisan('mqtt:listen')->assertSuccessful();

    expect($dispatched)->toHaveCount(2)
        ->and($dispatched[1])->toBeInstanceOf(IngestMessages::class)
        ->and($dispatched[1]->messages)->toHaveCount(1);
    $logger->shouldHaveReceived('error')->with('Could not dispatch a batch; keeping it buffered.', Mockery::any())->once();
});
