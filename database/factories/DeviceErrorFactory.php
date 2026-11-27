<?php

namespace Database\Factories;

use App\Enums\ErrorSeverityEnum;
use App\Models\Device;
use App\Models\DeviceError;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceError>
 */
class DeviceErrorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $occurredAt = now()->startOfMinute();

        return [
            'device_id' => Device::factory(),
            'occurred_at' => $occurredAt,
            'received_at' => $occurredAt->copy()->addSeconds(fake()->numberBetween(0, 5)),
            'severity' => fake()->randomElement(ErrorSeverityEnum::cases()),
            'code' => fake()->randomElement(['SENSOR_UNRESPONSIVE', 'READING_OUT_OF_RANGE', 'LOW_BATTERY']),
            'sensor' => fake()->randomElement(['temperature', 'humidity', 'wind', null]),
            'message' => fake()->sentence(),
        ];
    }

    /**
     * Indicate that the error happened the given number of days ago.
     */
    public function daysOld(int $days): static
    {
        return $this->state(function (array $attributes) use ($days) {
            $occurredAt = now()->subDays($days)->startOfMinute();

            return [
                'occurred_at' => $occurredAt,
                'received_at' => $occurredAt,
            ];
        });
    }
}
