<?php

namespace Database\Factories;

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * Define the model's default state: a provisioned device that has never connected.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'device_id' => fake()->unique()->numerify('ws-#####'),
            'name' => fake()->city().' Weather Station',
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'elevation_meters' => fake()->numberBetween(0, 1500),
            'status' => DeviceStatusEnum::Offline,
        ];
    }

    /**
     * Indicate that the device is connected and reporting.
     */
    public function online(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DeviceStatusEnum::Online,
            'status_session' => (string) now()->timestamp,
            'status_changed_at' => now(),
            'last_seen_at' => now(),
        ]);
    }

    /**
     * Indicate that the device has sent a health report.
     */
    public function withHealth(): static
    {
        return $this->state(fn (array $attributes) => [
            'battery_percent' => fake()->numberBetween(5, 100),
            'rssi_dbm' => fake()->numberBetween(-110, -40),
            'firmware' => fake()->randomElement(['1.3.0', '1.4.1', '1.4.2']),
            'uptime_seconds' => fake()->numberBetween(60, 2_592_000),
            'health_reported_at' => now(),
        ]);
    }
}
