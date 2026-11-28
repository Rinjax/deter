<?php

use App\Models\Device;
use App\Models\Reading;
use Database\Seeders\WeatherWarningSeeder;
use Livewire\Livewire;

test('gives online devices weather the warnings card shows', function () {
    Device::factory()->count(5)->online()->create();
    Device::factory()->count(5)->wentOffline()->create();

    $this->seed(WeatherWarningSeeder::class);

    $devices = Livewire::test('weather-warnings')->instance()->devices;
    $warnedIds = Device::query()->whereIn('device_id', array_column($devices, 'identifier'))->pluck('status');

    expect($devices)->toHaveCount(3)
        ->and($warnedIds->every(fn ($status) => $status->value === 'online'))->toBeTrue()
        ->and(collect($devices)->every(fn (array $device) => $device['warnings'] !== []))->toBeTrue();
});

test('replaces the reading already at the current minute', function () {
    $device = Device::factory()->online()->create();
    Reading::factory()->for($device)->create(['recorded_at' => now()->startOfMinute(), 'temperature_celsius' => 15, 'wind_gust_ms' => 5]);

    $this->seed(WeatherWarningSeeder::class);

    expect(Reading::query()->count())->toBe(1)
        ->and(Livewire::test('weather-warnings')->instance()->devices)->toHaveCount(1);
});
