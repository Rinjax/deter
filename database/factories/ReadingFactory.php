<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\Reading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reading>
 */
class ReadingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Readings for one device must have distinct recorded_at values (they form the
     * primary key), so use sequence() when creating several for the same device.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $windSpeed = fake()->randomFloat(1, 0, 20);
        $recordedAt = now()->startOfMinute();

        return [
            'device_id' => Device::factory(),
            'recorded_at' => $recordedAt,
            'received_at' => $recordedAt->copy()->addSeconds(fake()->numberBetween(0, 5)),
            'temperature_celsius' => fake()->randomFloat(1, -10, 35),
            'humidity_percent' => fake()->randomFloat(1, 20, 100),
            'wind_speed_ms' => $windSpeed,
            'wind_gust_ms' => round($windSpeed + fake()->randomFloat(1, 0, 8), 1),
            'wind_direction_deg' => fake()->numberBetween(0, 359),
        ];
    }

    /**
     * Indicate that the reading was taken the given number of days ago.
     */
    public function daysOld(int $days): static
    {
        return $this->state(function (array $attributes) use ($days) {
            $recordedAt = now()->subDays($days)->startOfMinute();

            return [
                'recorded_at' => $recordedAt,
                'received_at' => $recordedAt,
            ];
        });
    }
}
