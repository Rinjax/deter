<?php

use App\Enums\ErrorSeverityEnum;
use App\Enums\MessageTypeEnum;
use App\Jobs\IngestMessages;
use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceError;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;

beforeEach(function () {
    $this->freezeTime();
    $this->device = Device::factory()->create();

    // CI has no Redis, so the last-seen write is stubbed, as in IngestReadingsTest.
    Redis::shouldReceive('zadd')->byDefault();
});

function deviceErrorMessage(int $deviceId, CarbonImmutable $occurredAt, array $values = []): IncomingMessage
{
    return new IncomingMessage(
        type: MessageTypeEnum::Errors,
        deviceId: $deviceId,
        deviceIdentifier: 'ws-00042',
        occurredAt: $occurredAt,
        receivedAt: CarbonImmutable::now(),
        values: ['severity' => 'error', 'code' => 'SENSOR_UNRESPONSIVE', 'sensor' => 'humidity', 'message' => 'No response from humidity sensor', ...$values],
    );
}

test('stores each device error', function () {
    $occurredAt = CarbonImmutable::now()->subSeconds(3);

    (new IngestMessages(MessageTypeEnum::Errors, [deviceErrorMessage($this->device->id, $occurredAt)]))->handle();

    expect(DeviceError::query()->sole())
        ->device_id->toBe($this->device->id)
        ->occurred_at->getTimestamp()->toBe($occurredAt->getTimestamp())
        ->severity->toBe(ErrorSeverityEnum::Error)
        ->code->toBe('SENSOR_UNRESPONSIVE')
        ->sensor->toBe('humidity');
});

test('a repeated error is stored once', function () {
    $message = deviceErrorMessage($this->device->id, CarbonImmutable::now()->subSeconds(3));

    (new IngestMessages(MessageTypeEnum::Errors, [$message]))->handle();
    (new IngestMessages(MessageTypeEnum::Errors, [$message]))->handle();

    expect(DeviceError::query()->count())->toBe(1);
});

test('an error that took too long to arrive opens a delivery-latency alert', function () {
    (new IngestMessages(MessageTypeEnum::Errors, [deviceErrorMessage($this->device->id, CarbonImmutable::now()->subMinutes(5))]))->handle();

    expect(Alert::query()->sole()->check_name)->toBe('delivery_latency');
});
