<?php

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Livewire\Livewire;

test('the map is given every device with its position and status', function () {
    $online = Device::factory()->online()->create(['latitude' => 51.5, 'longitude' => -0.12]);
    Device::factory()->create();

    $component = Livewire::test('device-map');

    expect($component->get('devices'))->toHaveCount(2)
        ->and($component->get('devices')[0])->toBe([
            'identifier' => $online->device_id,
            'name' => $online->name,
            'latitude' => 51.5,
            'longitude' => -0.12,
            'status' => 'online',
        ]);
    $component->assertSee('2 devices, 1 online');
});

test('the map page shows the device map', function () {
    $this->get(route('map'))->assertOk()->assertSeeLivewire('device-map');
});

test('factory devices are placed in the uk', function () {
    Device::factory()->count(20)->create()->each(function (Device $device) {
        expect($device->latitude)->toBeBetween(49.9, 59.0)
            ->and($device->longitude)->toBeBetween(-8.2, 1.8);
    });
});

test('mixed status gives online, gone offline and never connected devices', function () {
    $devices = Device::factory()->count(200)->withMixedStatus()->create();

    expect($devices->where('status', DeviceStatusEnum::Online))->not->toBeEmpty()
        ->and($devices->where('status', DeviceStatusEnum::Offline)->whereNotNull('last_seen_at'))->not->toBeEmpty()
        ->and($devices->whereNull('last_seen_at'))->not->toBeEmpty();
});

test('the map can be filtered to one status', function (string $status, int $expected) {
    Device::factory()->count(3)->online()->create();
    Device::factory()->count(2)->wentOffline()->create();

    $devices = Livewire::withQueryParams(['status' => $status])->test('device-map')->get('devices');

    expect($devices)->toHaveCount($expected)
        ->and(collect($devices)->pluck('status')->unique()->count())->toBe($expected === 5 ? 2 : 1);
})->with([
    'online' => ['online', 3],
    'offline' => ['offline', 2],
    'unknown status shows all' => ['sleeping', 5],
]);

test('a filtered map says so and links back to all devices', function () {
    $this->get(route('map', ['status' => 'offline']))
        ->assertOk()
        ->assertSee('Offline only')
        ->assertSee('Show all');

    $this->get(route('map'))->assertOk()->assertDontSee('Show all');
});
