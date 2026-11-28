<?php

use App\Checks\BatchHistory;
use App\Checks\CheckContext;
use App\Enums\MessageTypeEnum;
use App\Models\Device;
use App\Models\DeviceHealthReport;
use App\Models\Reading;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->now = CarbonImmutable::parse('2026-11-28 12:00:00');
});

function readingAt(int $deviceId, CarbonImmutable $at): IncomingMessage
{
    return new IncomingMessage(
        type: MessageTypeEnum::Readings,
        deviceId: $deviceId,
        deviceIdentifier: 'ws-00001',
        occurredAt: $at->addMilliseconds(500),
        receivedAt: $at->addSeconds(1),
        values: [],
    );
}

/**
 * Stores readings for a device, $minutesAgo before now, as the ingest job would have.
 */
function storeReadings(Device $device, CarbonImmutable $now, int ...$minutesAgo): void
{
    foreach ($minutesAgo as $minutes) {
        Reading::factory()->for($device)->create([
            'recorded_at' => $now->subMinutes($minutes),
            'temperature_celsius' => $minutes,
        ]);
    }
}

test('gives the readings from before the message, newest first', function () {
    $device = Device::factory()->create();
    storeReadings($device, $this->now, 3, 1, 2, 0);

    $context = CheckContext::for(readingAt($device->id, $this->now));

    // The reading at 0 minutes is the message's own row, so it is left out.
    expect($context->previousReadings(2)->pluck('temperature_celsius')->all())->toBe([1.0, 2.0])
        ->and($context->previousReadings()->pluck('temperature_celsius')->all())->toBe([1.0]);
});

test('a message in a batch sees older messages from the same batch, but not newer ones', function () {
    $device = Device::factory()->create();
    storeReadings($device, $this->now, 2, 1, 0);

    $history = new BatchHistory([
        $older = readingAt($device->id, $this->now->subMinute()),
        $newer = readingAt($device->id, $this->now),
    ]);

    expect((new CheckContext($older, $history))->previousReadings(5)->pluck('temperature_celsius')->all())->toBe([2.0])
        ->and((new CheckContext($newer, $history))->previousReadings(5)->pluck('temperature_celsius')->all())->toBe([1.0, 2.0]);
});

test('a device with no history gets an empty list', function () {
    $device = Device::factory()->create();

    expect(CheckContext::for(readingAt($device->id, $this->now))->previousReadings(3))->toBeEmpty();
});

test('gives earlier health reports and the device', function () {
    $device = Device::factory()->create();
    DeviceHealthReport::factory()->for($device)->create(['reported_at' => $this->now->subMinutes(15), 'battery_percent' => 40]);

    $context = CheckContext::for(readingAt($device->id, $this->now));

    expect($context->previousHealthReports()->sole()->battery_percent)->toBe(40)
        ->and($context->device()->is($device))->toBeTrue();
});

test('each lookup is one query for the whole batch, and only when a check asks', function () {
    $devices = Device::factory()->count(3)->create();
    $devices->each(fn (Device $device) => storeReadings($device, $this->now, 2, 1));

    $messages = $devices->map(fn (Device $device) => readingAt($device->id, $this->now))->all();
    $history = new BatchHistory($messages);

    DB::enableQueryLog();
    $contexts = array_map(fn (IncomingMessage $message) => new CheckContext($message, $history), $messages);
    expect(DB::getQueryLog())->toBeEmpty();

    foreach ($contexts as $context) {
        $context->previousReadings(2);
        $context->previousReadings(2);
        $context->device();
    }

    // Devices, then devices with their readings (the eager load is two queries).
    expect(DB::getQueryLog())->toHaveCount(3);
});
