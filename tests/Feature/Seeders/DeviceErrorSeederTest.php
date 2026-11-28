<?php

use App\Models\Device;
use App\Models\DeviceError;
use Database\Seeders\DeviceErrorSeeder;

test('seeds errors for existing devices within the retention window', function () {
    $this->freezeTime();
    Device::factory()->count(20)->create();

    $this->seed(DeviceErrorSeeder::class);

    $errors = DeviceError::query()->get();

    expect($errors)->not->toBeEmpty()
        ->and($errors->pluck('device_id')->diff(Device::query()->pluck('id')))->toBeEmpty()
        ->and($errors->min('occurred_at')->gte(now()->subDays(DeviceError::RETENTION_DAYS)->startOfSecond()))->toBeTrue()
        ->and($errors->max('occurred_at')->lte(now()))->toBeTrue();
});

test('seeds nothing when there are no devices', function () {
    $this->seed(DeviceErrorSeeder::class);

    expect(DeviceError::query()->count())->toBe(0);
});
