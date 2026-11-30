<?php

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;

test('counts online and offline devices', function () {
    Device::factory()->count(3)->online()->create();
    Device::factory()->count(2)->wentOffline()->create();
    Device::factory()->create();

    $component = Livewire::test('device-status-stats');

    expect($component->instance()->count(DeviceStatusEnum::Online))->toBe(3)
        ->and($component->instance()->count(DeviceStatusEnum::Offline))->toBe(3);
    $component->assertSeeInOrder(['Online', '3', 'Offline', '3']);
});

test('shows the total number of devices in the middle of the chart', function () {
    Device::factory()->count(3)->online()->create();
    Device::factory()->count(2)->wentOffline()->create();

    Livewire::test('device-status-stats')->assertSeeHtml('data-test="device-status-total"')->assertSeeInOrder(['5', 'devices', 'Online']);
});

test('shows a message instead of the chart when there are no devices', function () {
    Livewire::test('device-status-stats')
        ->assertSee('No devices yet')
        ->assertDontSeeHtml('pieChart(');
});

test('shows zero for a status with no devices', function () {
    Device::factory()->count(2)->online()->create();

    Livewire::test('device-status-stats')->assertSeeInOrder(['Online', '2', 'Offline', '0']);
});

test('the pie gets each status with its count and map link', function () {
    Device::factory()->count(4)->online()->create();
    Device::factory()->wentOffline()->create();

    $component = Livewire::test('device-status-stats')->assertSeeHtml('pieChart(');

    expect(collect($component->instance()->slices)->map(fn (array $slice) => Arr::only($slice, ['status', 'count', 'url']))->all())->toBe([
        ['status' => 'online', 'count' => 4, 'url' => route('map', ['status' => 'online'])],
        ['status' => 'offline', 'count' => 1, 'url' => route('map', ['status' => 'offline'])],
    ]);
});

test('the dashboard shows the status cards', function () {
    // CI has no Redis; the stale-devices card on the same page reads it.
    Redis::shouldReceive('zrangebyscore')->andReturn([]);

    $this->get(route('dashboard'))->assertOk()->assertSeeLivewire('device-status-stats');
});

test('each status links to the map filtered to its status', function () {
    Device::factory()->online()->create();

    Livewire::test('device-status-stats')
        ->assertSeeHtml('href="'.route('map', ['status' => 'online']).'"')
        ->assertSeeHtml('href="'.route('map', ['status' => 'offline']).'"');
});
