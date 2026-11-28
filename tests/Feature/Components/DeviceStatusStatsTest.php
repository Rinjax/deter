<?php

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;

test('counts online and offline devices', function () {
    Device::factory()->count(3)->online()->create();
    Device::factory()->count(2)->wentOffline()->create();
    Device::factory()->create();

    $component = Livewire::test('device-status-stats');

    expect($component->instance()->count(DeviceStatusEnum::Online))->toBe(3)
        ->and($component->instance()->count(DeviceStatusEnum::Offline))->toBe(3);
    $component->assertSeeInOrder(['Online devices', '3', 'Offline devices', '3']);
});

test('shows zero when there are no devices', function () {
    Livewire::test('device-status-stats')->assertSeeInOrder(['Online devices', '0', 'Offline devices', '0']);
});

test('the dashboard shows the status cards', function () {
    // CI has no Redis; the stale-devices card on the same page reads it.
    Redis::shouldReceive('zrangebyscore')->andReturn([]);

    $this->get(route('dashboard'))->assertOk()->assertSeeLivewire('device-status-stats');
});

test('each card links to the map filtered to its status', function () {
    Livewire::test('device-status-stats')
        ->assertSeeHtml('href="'.route('map', ['status' => 'online']).'"')
        ->assertSeeHtml('href="'.route('map', ['status' => 'offline']).'"');
});
