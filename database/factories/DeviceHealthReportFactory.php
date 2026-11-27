<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\DeviceHealthReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceHealthReport>
 */
class DeviceHealthReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $reportedAt = now()->startOfMinute();

        return [
            'device_id' => Device::factory(),
            'reported_at' => $reportedAt,
            'received_at' => $reportedAt->copy()->addSeconds(fake()->numberBetween(0, 5)),
            'battery_percent' => fake()->numberBetween(5, 100),
            'rssi_dbm' => fake()->numberBetween(-110, -40),
            'firmware' => fake()->randomElement(['1.3.0', '1.4.1', '1.4.2']),
            'uptime_seconds' => fake()->numberBetween(60, 2_592_000),
        ];
    }

    /**
     * Indicate that the report was sent the given number of days ago.
     */
    public function daysOld(int $days): static
    {
        return $this->state(function (array $attributes) use ($days) {
            $reportedAt = now()->subDays($days)->startOfMinute();

            return [
                'reported_at' => $reportedAt,
                'received_at' => $reportedAt,
            ];
        });
    }
}
