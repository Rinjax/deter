<?php

use App\Actions\MqttIngest\ApplyCheckOutcomes;
use App\Actions\MqttIngest\RecordLastSeen;
use App\Checks\RunMessageChecks;
use App\Enums\MessageTypeEnum;
use App\Jobs\IngestReadings;
use App\Models\Alert;
use App\Models\Device;
use App\Models\Reading;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;

beforeEach(function () {
    $this->freezeTime();
    $this->device = Device::factory()->create(['device_id' => 'ws-00042']);

    // CI has no Redis, so the last-seen write is checked by its arguments instead.
    Redis::shouldReceive('zadd')->byDefault();
});

function readingMessage(int $deviceId, CarbonImmutable $occurredAt, array $values = [], bool $shouldStore = true, ?CarbonImmutable $receivedAt = null): IncomingMessage
{
    return new IncomingMessage(
        type: MessageTypeEnum::Readings,
        deviceId: $deviceId,
        deviceIdentifier: 'ws-00042',
        occurredAt: $occurredAt,
        receivedAt: $receivedAt ?? CarbonImmutable::now(),
        values: [
            'temperature_celsius' => 21.4,
            'humidity_percent' => null,
            'wind_speed_ms' => null,
            'wind_gust_ms' => null,
            'wind_direction_deg' => null,
            ...$values,
        ],
        shouldStore: $shouldStore,
    );
}

test('stores each reading with its device, times and values', function () {
    $occurredAt = CarbonImmutable::now()->subSeconds(2);

    (new IngestReadings([readingMessage($this->device->id, $occurredAt, ['wind_direction_deg' => 270])]))->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);

    $stored = Reading::query()->sole();

    expect($stored->device_id)->toBe($this->device->id)
        ->and($stored->recorded_at->getTimestamp())->toBe($occurredAt->getTimestamp())
        ->and($stored->received_at->getTimestamp())->toBe(CarbonImmutable::now()->getTimestamp())
        ->and($stored->temperature_celsius)->toBe(21.4)
        ->and($stored->humidity_percent)->toBeNull()
        ->and($stored->wind_direction_deg)->toBe(270);
});

test('running the same batch twice stores each reading once', function () {
    $job = new IngestReadings([
        readingMessage($this->device->id, CarbonImmutable::now()->subMinutes(2)),
        readingMessage($this->device->id, CarbonImmutable::now()->subMinute()),
    ]);

    $job->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);
    $job->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);

    expect(Reading::query()->count())->toBe(2);
});

test('keeps the first copy when a device sends two readings for the same time', function () {
    $occurredAt = CarbonImmutable::now()->subMinute();

    (new IngestReadings([
        readingMessage($this->device->id, $occurredAt, ['temperature_celsius' => 21.4]),
        readingMessage($this->device->id, $occurredAt, ['temperature_celsius' => 30.0]),
    ]))->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);

    expect(Reading::query()->sole()->temperature_celsius)->toBe(21.4);
});

test('does not store a reading kept only for the clock-skew check', function () {
    (new IngestReadings([readingMessage($this->device->id, CarbonImmutable::now()->addHour(), shouldStore: false)]))->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);

    expect(Reading::query()->count())->toBe(0);
});

test('a reading from a device whose clock is far ahead is not stored but opens a clock-skew alert', function () {
    (new IngestReadings([readingMessage($this->device->id, CarbonImmutable::now()->addHour(), shouldStore: false)]))->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);

    expect(Reading::query()->count())->toBe(0)
        ->and(Alert::query()->sole())
        ->check_name->toBe('clock_skew')
        ->device_id->toBe($this->device->id)
        ->measured_value->toBe(3600.0);
});

test('a reading that took too long to arrive opens a delivery-latency alert', function () {
    (new IngestReadings([readingMessage($this->device->id, CarbonImmutable::now()->subMinutes(5))]))->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);

    expect(Alert::query()->sole())
        ->check_name->toBe('delivery_latency')
        ->measured_value->toBe(300.0)
        ->threshold->toBe(120.0);
});

test('records each device as last seen at its latest received time, in one command', function () {
    $other = Device::factory()->create(['device_id' => 'ws-00043']);
    $now = CarbonImmutable::now();

    Redis::shouldReceive('zadd')->once()->with(RecordLastSeen::KEY, 'GT', [
        $this->device->id => $now->getTimestamp(),
        $other->id => $now->subSeconds(5)->getTimestamp(),
    ]);

    (new IngestReadings([
        readingMessage($this->device->id, $now->subMinutes(2), receivedAt: $now->subSeconds(10)),
        readingMessage($this->device->id, $now->subMinute(), receivedAt: $now),
        readingMessage($other->id, $now->subMinute(), receivedAt: $now->subSeconds(5)),
    ]))->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);
});
