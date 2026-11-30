<?php

use App\Models\Device;
use App\Support\DeviceHealthColour;
use Livewire\Livewire;

test('battery is red below the low battery threshold, yellow below half, green above', function (int $percent, string $colour) {
    config(['checks.low_battery.threshold_percent' => 20]);

    expect(DeviceHealthColour::battery($percent))->toBe($colour);
})->with([
    [19, 'red'],
    [20, 'yellow'],
    [49, 'yellow'],
    [50, 'green'],
]);

test('signal is red below the weak signal threshold, yellow below -85 dBm, green above', function (int $dbm, string $colour) {
    config(['checks.weak_signal.threshold_dbm' => -100]);

    expect(DeviceHealthColour::signal($dbm))->toBe($colour);
})->with([
    [-101, 'red'],
    [-100, 'yellow'],
    [-86, 'yellow'],
    [-85, 'green'],
]);

test('firmware is red below the minimum version, green from it', function (string $version, string $colour) {
    config(['checks.old_firmware.minimum_version' => '1.4.0']);

    expect(DeviceHealthColour::firmware($version))->toBe($colour);
})->with([
    ['1.3.9', 'red'],
    ['1.4.0', 'green'],
    // 1.10.0 is newer than 1.4.0, which a plain text comparison would get wrong.
    ['1.10.0', 'green'],
]);

test('the details card colours the battery, signal and firmware badges', function () {
    config(['checks.old_firmware.minimum_version' => '1.4.0']);
    $device = Device::factory()->create(['battery_percent' => 12, 'rssi_dbm' => -70, 'firmware' => '1.3.0']);

    Livewire::test('device-details', ['device' => $device])
        ->assertSeeHtml('data-test="battery-badge" data-colour="red"')
        ->assertSeeHtml('data-test="signal-badge" data-colour="green"')
        ->assertSeeHtml('data-test="firmware-badge" data-colour="red"')
        ->assertSee(['12%', '-70 dBm', '1.3.0']);
});

test('the details card shows grey dashes when nothing has been reported', function () {
    $device = Device::factory()->create(['battery_percent' => null, 'rssi_dbm' => null, 'firmware' => null]);

    Livewire::test('device-details', ['device' => $device])
        ->assertSeeHtml('data-test="battery-badge" data-colour="zinc"')
        ->assertSeeHtml('data-test="signal-badge" data-colour="zinc"')
        ->assertSeeHtml('data-test="firmware-badge" data-colour="zinc"');
});
