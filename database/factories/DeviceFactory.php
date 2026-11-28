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
     * UK towns to place devices around, as [name, latitude, longitude].
     *
     * @var list<array{string, float, float}>
     */
    private const array TOWNS = [
        ['London', 51.5074, -0.1278],
        ['Birmingham', 52.4862, -1.8904],
        ['Manchester', 53.4808, -2.2426],
        ['Leeds', 53.8008, -1.5491],
        ['Sheffield', 53.3811, -1.4701],
        ['Newcastle', 54.9783, -1.6178],
        ['Nottingham', 52.9548, -1.1581],
        ['Leicester', 52.6369, -1.1398],
        ['Bristol', 51.4545, -2.5879],
        ['Oxford', 51.7520, -1.2577],
        ['Cambridge', 52.2053, 0.1218],
        ['Norwich', 52.6309, 1.2974],
        ['Brighton', 50.8225, -0.1372],
        ['Southampton', 50.9097, -1.4044],
        ['Exeter', 50.7184, -3.5339],
        ['Plymouth', 50.3755, -4.1427],
        ['York', 53.9600, -1.0873],
        ['Lincoln', 53.2307, -0.5406],
        ['Shrewsbury', 52.7073, -2.7553],
        ['Lancaster', 54.0466, -2.8007],
        ['Carlisle', 54.8925, -2.9329],
        ['Cardiff', 51.4816, -3.1791],
        ['Swansea', 51.6214, -3.9436],
        ['Aberystwyth', 52.4153, -4.0829],
        ['Glasgow', 55.8642, -4.2518],
        ['Edinburgh', 55.9533, -3.1883],
        ['Stirling', 56.1165, -3.9369],
        ['Dundee', 56.4620, -2.9707],
        ['Aberdeen', 57.1497, -2.0943],
        ['Inverness', 57.4778, -4.2247],
        ['Fort William', 56.8198, -5.1052],
        ['Belfast', 54.5973, -5.9301],
        ['Derry', 54.9966, -7.3086],
    ];

    /**
     * How far a device can be from its town, in degrees (about 5km).
     */
    private const float SPREAD_DEGREES = 0.05;

    /**
     * Define the model's default state: a provisioned device that has never connected.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        /** @var array{string, float, float} $town */
        $town = fake()->randomElement(self::TOWNS);
        [$name, $latitude, $longitude] = $town;

        return [
            'device_id' => fake()->unique()->numerify('ws-#####'),
            'name' => $name.' Weather Station',
            'latitude' => round($latitude + fake()->randomFloat(4, -self::SPREAD_DEGREES, self::SPREAD_DEGREES), 6),
            'longitude' => round($longitude + fake()->randomFloat(4, -self::SPREAD_DEGREES, self::SPREAD_DEGREES), 6),
            'elevation_meters' => fake()->numberBetween(0, 400),
            'status' => DeviceStatusEnum::Offline,
        ];
    }

    /**
     * Indicate that the device is connected and reporting.
     */
    public function online(): static
    {
        return $this->state(fn (array $attributes) => $this->onlineAttributes());
    }

    /**
     * Indicate that the device was connected, but went offline some time in the last two days.
     */
    public function wentOffline(): static
    {
        return $this->state(fn (array $attributes) => $this->wentOfflineAttributes());
    }

    /**
     * Give each device a random status: mostly online, some gone offline, a few never connected.
     */
    public function withMixedStatus(): static
    {
        return $this->state(fn (array $attributes) => match (true) {
            fake()->boolean(80) => $this->onlineAttributes(),
            fake()->boolean(75) => $this->wentOfflineAttributes(),
            default => [],
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function onlineAttributes(): array
    {
        return [
            'status' => DeviceStatusEnum::Online,
            'status_session' => (string) now()->timestamp,
            'status_changed_at' => now(),
            'last_seen_at' => now(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function wentOfflineAttributes(): array
    {
        $wentOfflineAt = fake()->dateTimeBetween('-2 days', '-10 minutes');

        return [
            'status' => DeviceStatusEnum::Offline,
            'status_session' => (string) $wentOfflineAt->getTimestamp(),
            'status_changed_at' => $wentOfflineAt,
            'last_seen_at' => $wentOfflineAt,
        ];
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
