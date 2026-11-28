<?php

use App\Actions\MqttIngest\ApplyCheckOutcomes;
use App\Actions\MqttIngest\RecordLastSeen;
use App\Checks\RunMessageChecks;
use App\Enums\MessageTypeEnum;
use App\Events\AlertOpened;
use App\Jobs\IngestHealthReports;
use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceHealthReport;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;

beforeEach(function () {
    $this->freezeTime();
    $this->device = Device::factory()->create(['device_id' => 'ws-00042', 'health_reported_at' => null]);

    // CI has no Redis, so the last-seen write is stubbed, as in IngestReadingsTest.
    Redis::shouldReceive('zadd')->byDefault();
});

function healthReportMessage(int $deviceId, CarbonImmutable $occurredAt, array $values = []): IncomingMessage
{
    return new IncomingMessage(
        type: MessageTypeEnum::Health,
        deviceId: $deviceId,
        deviceIdentifier: 'ws-00042',
        occurredAt: $occurredAt,
        receivedAt: CarbonImmutable::now(),
        values: ['battery_percent' => 87, 'rssi_dbm' => -67, 'firmware' => '1.4.2', 'uptime_seconds' => 86400, ...$values],
    );
}

function ingestHealth(array $messages): void
{
    (new IngestHealthReports($messages))->handle(new RecordLastSeen, new RunMessageChecks, new ApplyCheckOutcomes);
}

test('stores each report and copies the latest onto the device', function () {
    $now = CarbonImmutable::now();

    ingestHealth([
        healthReportMessage($this->device->id, $now->subMinutes(15), ['battery_percent' => 90]),
        healthReportMessage($this->device->id, $now->subMinute(), ['battery_percent' => 85, 'firmware' => null]),
    ]);

    expect(DeviceHealthReport::query()->count())->toBe(2)
        ->and($this->device->fresh())
        ->battery_percent->toBe(85)
        ->rssi_dbm->toBe(-67)
        ->firmware->toBeNull()
        ->uptime_seconds->toBe(86400)
        ->health_reported_at->getTimestamp()->toBe($now->subMinute()->getTimestamp());
});

test('an older report arriving late does not overwrite the device', function () {
    $now = CarbonImmutable::now();

    ingestHealth([healthReportMessage($this->device->id, $now->subMinute(), ['battery_percent' => 85])]);
    ingestHealth([healthReportMessage($this->device->id, $now->subMinutes(30), ['battery_percent' => 99])]);

    expect($this->device->fresh()->battery_percent)->toBe(85)
        ->and(DeviceHealthReport::query()->count())->toBe(2);
});

test('running the same batch twice stores each report once', function () {
    $messages = [healthReportMessage($this->device->id, CarbonImmutable::now()->subMinute())];

    ingestHealth($messages);
    ingestHealth($messages);

    expect(DeviceHealthReport::query()->count())->toBe(1);
});

test('a low battery and a weak signal each open an alert and broadcast it', function () {
    Event::fake([AlertOpened::class]);

    ingestHealth([healthReportMessage($this->device->id, CarbonImmutable::now(), ['battery_percent' => 12, 'rssi_dbm' => -108])]);

    expect(Alert::query()->orderBy('check_name')->get(['check_name', 'measured_value'])->toArray())->toBe([
        ['check_name' => 'low_battery', 'measured_value' => 12.0],
        ['check_name' => 'weak_signal', 'measured_value' => -108.0],
    ]);
    Event::assertDispatchedTimes(AlertOpened::class, 2);
});

test('old firmware opens an alert without a value', function () {
    config(['checks.old_firmware.minimum_version' => '1.4.0']);

    ingestHealth([healthReportMessage($this->device->id, CarbonImmutable::now(), ['firmware' => '1.3.0'])]);

    expect(Alert::query()->get(['check_name', 'measured_value', 'threshold'])->toArray())->toBe([
        ['check_name' => 'old_firmware', 'measured_value' => null, 'threshold' => null],
    ]);
});

test('a healthy report opens no alerts', function () {
    ingestHealth([healthReportMessage($this->device->id, CarbonImmutable::now())]);

    expect(Alert::query()->count())->toBe(0);
});
