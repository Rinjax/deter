<?php

use App\Console\Commands\ListenForMqttMessages;
use App\Enums\MessageTypeEnum;
use App\Models\Device;
use App\Mqtt\IngestClientFactory;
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
    $logger->shouldHaveReceived('info')->with('Messages received.', Mockery::on(
        fn (array $context) => $context['counts']['readings'] === 2 && $context['rejected'] === ['unknown_device' => 1]
    ))->once();
});
