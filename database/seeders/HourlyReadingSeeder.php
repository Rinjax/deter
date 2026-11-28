<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\HourlyReading;
use App\Models\Reading;
use Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Rolls the seeded raw readings up into hourly_readings, one row per device
 * per hour, so the hourly history matches the raw data exactly.
 *
 * Run after ReadingSeeder.
 */
class HourlyReadingSeeder extends Seeder
{
    private const INSERT_CHUNK_SIZE = 1000;

    public function run(): void
    {
        Device::query()->each(function (Device $device) {
            DB::transaction(function () use ($device) {
                LazyCollection::make(fn () => yield from $this->hours($device))
                    ->chunk(self::INSERT_CHUNK_SIZE)
                    ->each(fn (LazyCollection $rows) => HourlyReading::query()->insert($rows->values()->all()));
            });
        });
    }

    /**
     * Walk one device's readings in time order and yield a summary each time the hour changes.
     *
     * @return Generator<int, array<string, int|float|string|null>>
     */
    private function hours(Device $device): Generator
    {
        $hour = null;
        $readings = [];

        $cursor = Reading::query()
            ->where('device_id', $device->id)
            ->orderBy('recorded_at')
            ->toBase()
            ->cursor();

        foreach ($cursor as $reading) {
            // recorded_at comes back as "Y-m-d H:i:s", so the first 13 characters are the hour.
            $readingHour = substr((string) $reading->recorded_at, 0, 13).':00:00';

            if ($hour !== null && $readingHour !== $hour) {
                yield $this->summarise($device->id, $hour, $readings);
                $readings = [];
            }

            $hour = $readingHour;
            $readings[] = $reading;
        }

        if ($hour !== null) {
            yield $this->summarise($device->id, $hour, $readings);
        }
    }

    /**
     * @param  list<object>  $readings
     * @return array<string, int|float|string|null>
     */
    private function summarise(int $deviceId, string $hour, array $readings): array
    {
        $values = fn (string $column) => array_map(
            fn ($value) => (float) $value,
            array_values(array_filter(array_column($readings, $column), fn ($value) => $value !== null)),
        );

        $temperatures = $values('temperature_celsius');
        $gusts = $values('wind_gust_ms');

        return [
            'device_id' => $deviceId,
            'hour' => $hour,
            'reading_count' => count($readings),
            'temperature_celsius_min' => $temperatures === [] ? null : min($temperatures),
            'temperature_celsius_avg' => $this->average($temperatures),
            'temperature_celsius_max' => $temperatures === [] ? null : max($temperatures),
            'humidity_percent_avg' => $this->average($values('humidity_percent')),
            'wind_speed_ms_avg' => $this->average($values('wind_speed_ms')),
            'wind_gust_ms_max' => $gusts === [] ? null : max($gusts),
            'wind_direction_deg_avg' => $this->averageDirection($values('wind_direction_deg')),
        ];
    }

    /**
     * @param  list<float>  $values
     */
    private function average(array $values): ?float
    {
        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }

    /**
     * Directions are averaged as compass bearings, not plain numbers:
     * 350° and 10° average to 0° (north), not 180° (south).
     *
     * @param  list<float>  $degrees
     */
    private function averageDirection(array $degrees): ?int
    {
        if ($degrees === []) {
            return null;
        }

        $sin = array_sum(array_map(fn (float $degree) => sin(deg2rad($degree)), $degrees));
        $cos = array_sum(array_map(fn (float $degree) => cos(deg2rad($degree)), $degrees));

        return (int) round(fmod(rad2deg(atan2($sin, $cos)) + 360, 360)) % 360;
    }
}
