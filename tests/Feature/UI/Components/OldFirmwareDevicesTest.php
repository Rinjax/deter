<?php

use App\Models\Device;
use Livewire\Livewire;

beforeEach(function () {
    config(['checks.old_firmware.minimum_version' => '1.4.0']);
});

test('the dashboard old firmware card links to the list', function () {
    Livewire::test('fleet-health-stats')
        ->assertSeeHtml('href="'.route('devices.old-firmware').'"');
});

test('the old firmware page shows the list', function () {
    $this->get(route('devices.old-firmware'))
        ->assertOk()
        ->assertSee('1.4.0')
        ->assertSeeLivewire('old-firmware-devices');
});

test('lists only devices older than the minimum version', function () {
    $old = Device::factory()->create(['name' => 'Old Station', 'firmware' => '1.3.0']);
    Device::factory()->create(['name' => 'Current Station', 'firmware' => '1.4.0']);
    // Newer than 1.4.0, though a text comparison would say older.
    Device::factory()->create(['name' => 'Newer Station', 'firmware' => '1.10.0']);
    Device::factory()->create(['name' => 'Unknown Station', 'firmware' => null]);

    Livewire::test('old-firmware-devices')
        ->assertSee('Old Station')
        ->assertDontSee('Current Station')
        ->assertDontSee('Newer Station')
        ->assertDontSee('Unknown Station');

    expect(Device::query()->onOldFirmware()->pluck('id')->all())->toBe([$old->id]);
});

test('each row opens the device page', function () {
    $device = Device::factory()->create(['device_id' => 'ws-00042', 'firmware' => '1.3.0']);

    Livewire::test('old-firmware-devices')
        ->assertSeeHtml('data-test="device-row-ws-00042"')
        ->assertSeeHtml('href="'.route('devices.show', $device->device_id).'"');
});

test('says so when no device is on old firmware', function () {
    Device::factory()->create(['firmware' => '1.4.2']);

    Livewire::test('old-firmware-devices')->assertSee('Every device is on the minimum firmware or newer.');
});
