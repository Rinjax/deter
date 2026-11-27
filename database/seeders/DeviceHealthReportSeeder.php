<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\DeviceHealthReport;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Seeds one health report every 15 minutes for every device, covering the
 * whole retention window (DeviceHealthReport::RETENTION_DAYS), then copies
 * each device's newest report onto the device row, as ingest will.
 *
 * Battery behaves like a solar-powered station: it charges in daylight and
 * drains at night. Uptime grows by 15 minutes per report, with the odd reboot.
 */
class DeviceHealthReportSeeder extends Seeder
{
    /**
     * Devices report health every 15 minutes.
     */
    private const REPORT_INTERVAL_MINUTES = 15;

    /**
     * Chance that a device rebooted since its previous report (roughly once every 3 weeks).
     */
    private const REBOOT_CHANCE = 1 / 2000;

    private const INSERT_CHUNK_SIZE = 1000;

    /**
     * Firmware versions to pick from when a device has none yet.
     */
    private const FIRMWARE_VERSIONS = ['1.3.0', '1.4.1', '1.4.2'];

    public function run(): void
    {
        // Reports land on the quarter-hour: 12:00, 12:15, 12:30, ...
        $end = now()->startOfMinute();
        $end = $end->subMinutes($end->minute % self::REPORT_INTERVAL_MINUTES);
        $start = $end
            ->subDays(DeviceHealthReport::RETENTION_DAYS)
            ->addMinutes(self::REPORT_INTERVAL_MINUTES);

        Device::query()->each(function (Device $device) use ($start, $end) {
            DB::transaction(function () use ($device, $start, $end) {
                $newestReport = null;

                LazyCollection::make(fn () => yield from $this->series($device, $start, $end))
                    ->chunk(self::INSERT_CHUNK_SIZE)
                    ->each(function (LazyCollection $reports) use (&$newestReport) {
                        DeviceHealthReport::query()->insert($reports->values()->all());
                        $newestReport = $reports->last();
                    });

                if ($newestReport !== null) {
                    $this->copyToDevice($device, $newestReport);
                }
            });
        });
    }

    /**
     * Generate the health reports for one device, oldest first.
     *
     * @return Generator<int, array<string, int|string>>
     */
    private function series(Device $device, CarbonImmutable $start, CarbonImmutable $end): Generator
    {
        $firmware = $device->firmware ?? self::FIRMWARE_VERSIONS[array_rand(self::FIRMWARE_VERSIONS)];
        $baseSignalStrength = mt_rand(-100, -50);
        $solarOffsetHours = $device->longitude / 15;

        $battery = (float) mt_rand(50, 100);
        $uptime = mt_rand(0, 10 * 86400);
        $intervalSeconds = self::REPORT_INTERVAL_MINUTES * 60;

        for ($timestamp = $start->getTimestamp(); $timestamp <= $end->getTimestamp(); $timestamp += $intervalSeconds) {
            $solarHour = fmod(($timestamp % 86400) / 3600 + $solarOffsetHours + 24, 24);
            $isDaylight = $solarHour >= 7 && $solarHour < 18;

            // Roughly balanced over a day (11 h charging, 13 h draining), so it wanders rather than sitting at 100%.
            $battery += $isDaylight ? $this->randomBetween(0.2, 0.8) : -$this->randomBetween(0.3, 0.5);
            $battery = max(5, min(100, $battery));

            $uptime = mt_rand() / mt_getrandmax() < self::REBOOT_CHANCE
                ? mt_rand(0, $intervalSeconds)
                : $uptime + $intervalSeconds;

            yield [
                'device_id' => $device->id,
                'reported_at' => gmdate('Y-m-d H:i:s', $timestamp),
                'received_at' => gmdate('Y-m-d H:i:s', $timestamp + mt_rand(0, 5)),
                'battery_percent' => (int) round($battery),
                'rssi_dbm' => $baseSignalStrength + mt_rand(-4, 4),
                'firmware' => $firmware,
                'uptime_seconds' => $uptime,
            ];
        }
    }

    /**
     * The device row holds a copy of its newest health report, and last_seen_at
     * is the time of its last message of any type, so only move that forward.
     *
     * @param  array<string, int|string>  $report
     */
    private function copyToDevice(Device $device, array $report): void
    {
        $reportedAt = CarbonImmutable::parse($report['reported_at']);

        $device->fill([
            'battery_percent' => $report['battery_percent'],
            'rssi_dbm' => $report['rssi_dbm'],
            'firmware' => $report['firmware'],
            'uptime_seconds' => $report['uptime_seconds'],
            'health_reported_at' => $reportedAt,
        ]);

        if ($device->last_seen_at === null || $device->last_seen_at->lt($reportedAt)) {
            $device->last_seen_at = $reportedAt;
        }

        $device->save();
    }

    private function randomBetween(float $minimum, float $maximum): float
    {
        return $minimum + mt_rand() / mt_getrandmax() * ($maximum - $minimum);
    }
}
