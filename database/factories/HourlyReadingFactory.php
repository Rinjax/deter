<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\HourlyReading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HourlyReading>
 */
class HourlyReadingFactory extends Factory
{
    /**
     * Define the model's default state: a complete hour (60 readings).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $temperatureMin = fake()->randomFloat(1, -10, 25);
        $windSpeedAvg = fake()->randomFloat(1, 0, 15);

        return [
            'device_id' => Device::factory(),
            'hour' => now()->subHour()->startOfHour(),
            'reading_count' => 60,
            'temperature_celsius_min' => $temperatureMin,
            'temperature_celsius_avg' => round($temperatureMin + fake()->randomFloat(1, 0, 3), 1),
            'temperature_celsius_max' => round($temperatureMin + fake()->randomFloat(1, 3, 6), 1),
            'humidity_percent_avg' => fake()->randomFloat(1, 20, 100),
            'wind_speed_ms_avg' => $windSpeedAvg,
            'wind_gust_ms_max' => round($windSpeedAvg + fake()->randomFloat(1, 2, 10), 1),
            'wind_direction_deg_avg' => fake()->numberBetween(0, 359),
        ];
    }
}
