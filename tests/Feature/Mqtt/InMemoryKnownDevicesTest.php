<?php

use App\Models\Device;
use App\Mqtt\KnownDevices\InMemoryKnownDevices;
use App\Mqtt\KnownDevices\KnownDevicesInterface;

test('maps provisioned device IDs to their database IDs', function () {
    $device = Device::factory()->create(['device_id' => 'ws-00042']);
    $knownDevices = new InMemoryKnownDevices;

    expect($knownDevices->refresh())->toBe(1)
        ->and($knownDevices->idFor('ws-00042'))->toBe($device->id)
        ->and($knownDevices->idFor('ws-99999'))->toBeNull();
});

test('only reloads once the refresh interval has passed', function () {
    $knownDevices = new InMemoryKnownDevices;
    $knownDevices->refresh();
    Device::factory()->create(['device_id' => 'ws-00042']);

    expect($knownDevices->refreshIfDue())->toBeNull()
        ->and($knownDevices->idFor('ws-00042'))->toBeNull();

    $this->travel(InMemoryKnownDevices::REFRESH_INTERVAL_SECONDS)->seconds();

    expect($knownDevices->refreshIfDue())->toBe(1)
        ->and($knownDevices->idFor('ws-00042'))->not->toBeNull();
});

test('the KnownDevices interface resolves to one shared in-memory instance', function () {
    expect(app(KnownDevicesInterface::class))->toBeInstanceOf(InMemoryKnownDevices::class)
        ->toBe(app(KnownDevicesInterface::class));
});
