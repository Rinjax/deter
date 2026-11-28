<?php

namespace Database\Factories;

use App\Enums\AlertStatusEnum;
use App\Enums\ErrorSeverityEnum;
use App\Models\Alert;
use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
class AlertFactory extends Factory
{
    /**
     * Define the model's default state: an open delivery-latency alert.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $openedAt = now()->subMinutes(10)->startOfSecond();

        return [
            'device_id' => Device::factory(),
            'check_name' => 'delivery_latency',
            'severity' => ErrorSeverityEnum::Warning,
            'status' => AlertStatusEnum::Open,
            'open_key' => fn (array $attributes) => Alert::openKey($attributes['device_id'], $attributes['check_name']),
            'opened_at' => $openedAt,
            'last_failed_at' => $openedAt,
            'last_evaluated_at' => $openedAt,
            'failure_count' => 1,
            'consecutive_passes' => 0,
            'measured_value' => 184,
            'threshold' => 120,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn () => [
            'status' => AlertStatusEnum::Resolved,
            'open_key' => null,
            'resolved_at' => now()->startOfSecond(),
        ]);
    }
}
