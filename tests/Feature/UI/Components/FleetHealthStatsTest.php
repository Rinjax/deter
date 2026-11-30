<?php

use App\Actions\MqttIngest\RecordLastSeen;
use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceError;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;

beforeEach(function () {
    // CI has no Redis, so the last-seen read is stubbed, as in the ingest tests.
    Redis::shouldReceive('zrangebyscore')->andReturn([])->byDefault();
});

test('counts only open alerts', function () {
    Alert::factory()->count(2)->create();
    Alert::factory()->resolved()->create();

    expect(Livewire::test('fleet-health-stats')->instance()->openAlerts)->toBe(2);
});

test('counts errors from the last 24 hours', function () {
    DeviceError::factory()->count(3)->create();
    DeviceError::factory()->daysOld(2)->create();

    expect(Livewire::test('fleet-health-stats')->instance()->errorsToday)->toBe(3);
});

test('counts devices below the low battery threshold', function () {
    config(['checks.low_battery.threshold_percent' => 20]);
    Device::factory()->create(['battery_percent' => 5]);
    Device::factory()->create(['battery_percent' => 19]);
    Device::factory()->create(['battery_percent' => 20]);
    Device::factory()->create(['battery_percent' => null]);

    expect(Livewire::test('fleet-health-stats')->instance()->lowBattery)->toBe(2);
});

test('counts devices below the minimum firmware version', function () {
    config(['checks.old_firmware.minimum_version' => '1.4.0']);
    Device::factory()->count(2)->create(['firmware' => '1.3.0']);
    Device::factory()->create(['firmware' => '1.4.0']);
    // Newer, though a text comparison would call it older.
    Device::factory()->create(['firmware' => '1.10.0']);
    Device::factory()->create(['firmware' => null]);

    expect(Livewire::test('fleet-health-stats')->instance()->oldFirmware)->toBe(2);
});

test('counts online devices that Redis has not heard from recently', function () {
    $this->freezeTime();
    $quiet = Device::factory()->online()->create();
    $quietButOffline = Device::factory()->wentOffline()->create();
    Device::factory()->online()->create();

    Redis::shouldReceive('zrangebyscore')
        ->once()
        ->with(RecordLastSeen::KEY, '-inf', '('.now()->subMinutes(5)->getTimestamp())
        ->andReturn([(string) $quiet->id, (string) $quietButOffline->id]);

    expect(Livewire::test('fleet-health-stats')->instance()->stale)->toBe(1);
});

test('shows every card at zero when there is nothing to count', function () {
    Livewire::test('fleet-health-stats')
        ->assertSeeInOrder(['Open alerts', '0', 'Errors (24h)', '0', 'Low battery', '0', 'Stale devices', '0', 'Old firmware', '0']);
});

test('the dashboard shows the fleet health cards', function () {
    $this->get(route('dashboard'))->assertOk()->assertSeeLivewire('fleet-health-stats');
});
