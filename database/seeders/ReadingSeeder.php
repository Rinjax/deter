<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\Reading;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Seeds one reading per minute for every device, covering the whole raw
 * retention window (Reading::RETENTION_DAYS), ending at the current minute.
 *
 * Each device gets a continuous series rather than independent random rows,
 * so charts look like weather: temperature follows a day/night cycle based on
 * the device's longitude, humidity moves opposite to temperature, and wind
 * speed and direction drift gradually.
 */
class ReadingSeeder extends Seeder
{
    /**
     * Rows per INSERT statement. 1,000 rows × 8 columns = 8,000 placeholders,
     * well under MySQL's limit (65,535) and SQLite's (32,766).
     */
    private const INSERT_CHUNK_SIZE = 1000;

    public function run(): void
    {
        $end = now()->startOfMinute();
        $start = $end->subDays(Reading::RETENTION_DAYS)->addMinute();

        Device::query()->each(function (Device $device) use ($start, $end) {
            DB::transaction(function () use ($device, $start, $end) {
                LazyCollection::make(fn () => yield from $this->series($device, $start, $end))
                    ->chunk(self::INSERT_CHUNK_SIZE)
                    ->each(fn (LazyCollection $rows) => Reading::query()->insert($rows->values()->all()));

                $this->touchLastSeen($device, $end);
            });
        });
    }

    /**
     * Generate the readings for one device, oldest first.
     *
     * Times are written as UTC strings because insert() bypasses model casts.
     *
     * @return Generator<int, array<string, int|float|string>>
     */
    private function series(Device $device, CarbonImmutable $start, CarbonImmutable $end): Generator
    {
        // Each device gets its own climate, so stations differ from each other.
        $baseTemperature = $this->randomBetween(2, 18);
        $dailyTemperatureRange = $this->randomBetween(6, 12);
        $baseHumidity = $this->randomBetween(60, 85);
        $meanWindSpeed = $this->randomBetween(2, 8);

        // Local solar time is UTC + longitude / 15 hours (east of Greenwich is ahead).
        $solarOffsetHours = $device->longitude / 15;

        $temperatureDrift = 0.0;
        $windSpeed = $meanWindSpeed;
        $windDirection = $this->randomBetween(0, 360);

        for ($timestamp = $start->getTimestamp(); $timestamp <= $end->getTimestamp(); $timestamp += 60) {
            $solarHour = fmod(($timestamp % 86400) / 3600 + $solarOffsetHours + 24, 24);

            // Coldest around 03:00 solar time, warmest around 15:00.
            $dailyCycle = sin(2 * M_PI * ($solarHour - 9) / 24);
            $temperatureDrift = $temperatureDrift * 0.999 + $this->randomBetween(-0.05, 0.05);
            $temperature = $baseTemperature + $dailyTemperatureRange / 2 * $dailyCycle + $temperatureDrift;

            $humidity = $baseHumidity - ($temperature - $baseTemperature) * 2.5 + $this->randomBetween(-1, 1);

            // Pulled gently back towards the device's mean so it never runs away.
            $windSpeed += ($meanWindSpeed - $windSpeed) * 0.01 + $this->randomBetween(-0.4, 0.4);
            $windSpeed = $this->clamp($windSpeed, 0, 30);
            $windGust = $windSpeed + $this->randomBetween(0, $windSpeed * 0.5 + 1);
            $windDirection = fmod($windDirection + $this->randomBetween(-8, 8) + 360, 360);

            yield [
                'device_id' => $device->id,
                'recorded_at' => gmdate('Y-m-d H:i:s', $timestamp),
                'received_at' => gmdate('Y-m-d H:i:s', $timestamp + mt_rand(0, 5)),
                'temperature_celsius' => round($temperature, 1),
                'humidity_percent' => round($this->clamp($humidity, 20, 100), 1),
                'wind_speed_ms' => round($windSpeed, 1),
                'wind_gust_ms' => round($windGust, 1),
                'wind_direction_deg' => (int) floor($windDirection) % 360,
            ];
        }
    }

    /**
     * last_seen_at is the time of the device's last message of any type, so only move it forward.
     */
    private function touchLastSeen(Device $device, CarbonImmutable $lastReadingAt): void
    {
        if ($device->last_seen_at === null || $device->last_seen_at->lt($lastReadingAt)) {
            $device->update(['last_seen_at' => $lastReadingAt]);
        }
    }

    private function randomBetween(float $minimum, float $maximum): float
    {
        return $minimum + mt_rand() / mt_getrandmax() * ($maximum - $minimum);
    }

    private function clamp(float $value, float $minimum, float $maximum): float
    {
        return max($minimum, min($maximum, $value));
    }
}
