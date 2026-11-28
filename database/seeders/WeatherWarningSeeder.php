<?php

namespace Database\Seeders;

use App\Enums\DeviceStatusEnum;
use App\Enums\WeatherWarningEnum;
use App\Models\Device;
use App\Models\Reading;
use Illuminate\Database\Seeder;

/**
 * Gives a few online devices bad weather right now, so the dashboard's weather warnings
 * card has something to show. Run it on its own, after the other seeders:
 *
 *     php artisan db:seed --class=WeatherWarningSeeder
 *
 * It writes each device's reading for the current minute, replacing the one ReadingSeeder
 * wrote there. The card only looks at the last few minutes, so the warnings clear by
 * themselves; run it again for a new set.
 */
class WeatherWarningSeeder extends Seeder
{
    /**
     * Share of online devices that get bad weather, and at least this many devices.
     */
    private const SHARE_OF_DEVICES = 0.08;

    private const MINIMUM_DEVICES = 3;

    /**
     * The warnings each device can get, picked at random.
     */
    private const SCENARIOS = [
        [WeatherWarningEnum::Freezing],
        [WeatherWarningEnum::HighWind],
        [WeatherWarningEnum::ExtremeHeat],
        [WeatherWarningEnum::Freezing, WeatherWarningEnum::HighWind],
        [WeatherWarningEnum::ExtremeHeat, WeatherWarningEnum::HighWind],
    ];

    public function run(): void
    {
        $online = Device::query()->where('status', DeviceStatusEnum::Online);
        $count = max(self::MINIMUM_DEVICES, (int) round($online->count() * self::SHARE_OF_DEVICES));
        $recordedAt = now()->startOfMinute();

        $rows = $online->inRandomOrder()->limit($count)->pluck('id')->map(function (int $deviceId) use ($recordedAt) {
            $warnings = self::SCENARIOS[array_rand(self::SCENARIOS)];

            $temperature = match (true) {
                in_array(WeatherWarningEnum::Freezing, $warnings) => $this->randomBetween(-6, WeatherWarningEnum::FREEZING_CELSIUS),
                in_array(WeatherWarningEnum::ExtremeHeat, $warnings) => $this->randomBetween(WeatherWarningEnum::EXTREME_HEAT_CELSIUS, 36),
                default => $this->randomBetween(5, 20),
            };

            $gust = in_array(WeatherWarningEnum::HighWind, $warnings)
                ? $this->randomBetween(WeatherWarningEnum::HIGH_WIND_GUST_MS, 26)
                : $this->randomBetween(3, 10);

            return [
                'device_id' => $deviceId,
                'recorded_at' => $recordedAt,
                'received_at' => $recordedAt,
                'temperature_celsius' => $temperature,
                'humidity_percent' => $this->randomBetween(50, 90),
                // Average wind well below the gust, as in real weather.
                'wind_speed_ms' => round($gust * 0.6, 1),
                'wind_gust_ms' => $gust,
                'wind_direction_deg' => mt_rand(0, 359),
            ];
        })->all();

        Reading::query()->upsert(
            $rows,
            ['device_id', 'recorded_at'],
            ['received_at', 'temperature_celsius', 'humidity_percent', 'wind_speed_ms', 'wind_gust_ms', 'wind_direction_deg'],
        );
    }

    /**
     * Rounded to one decimal, as the columns store it. Rounding can't cross a threshold,
     * since the thresholds are themselves one-decimal values.
     */
    private function randomBetween(float $minimum, float $maximum): float
    {
        return round($minimum + mt_rand() / mt_getrandmax() * ($maximum - $minimum), 1);
    }
}
