<?php

namespace Database\Seeders;

use App\Enums\ErrorSeverityEnum;
use App\Models\Device;
use App\Models\DeviceError;
use Illuminate\Database\Seeder;

/**
 * Seeds a few device errors per device, at random times across the whole retention
 * window (DeviceError::RETENTION_DAYS). Errors are rare, so most devices get a handful
 * and some get none.
 *
 * Errors are not tied to when a device was online, so an offline device can have an
 * error from a time it wasn't connected.
 */
class DeviceErrorSeeder extends Seeder
{
    /**
     * Each device gets between none and this many errors, about 5 on average, so around
     * 1 in 30 of them land in the last 24 hours.
     */
    private const MAXIMUM_ERRORS_PER_DEVICE = 10;

    private const INSERT_CHUNK_SIZE = 1000;

    /**
     * Errors a station might send: [code, sensor, severity, message].
     */
    private const ERRORS = [
        ['SENSOR_UNRESPONSIVE', 'wind', ErrorSeverityEnum::Error, 'Anemometer not responding'],
        ['SENSOR_UNRESPONSIVE', 'temperature', ErrorSeverityEnum::Error, 'Temperature sensor not responding'],
        ['SENSOR_UNRESPONSIVE', 'humidity', ErrorSeverityEnum::Error, 'Humidity sensor not responding'],
        ['READING_OUT_OF_RANGE', 'temperature', ErrorSeverityEnum::Warning, 'Temperature reading outside sensor range'],
        ['READING_OUT_OF_RANGE', 'humidity', ErrorSeverityEnum::Warning, 'Humidity reading above 100%'],
        ['WIND_VANE_STUCK', 'wind', ErrorSeverityEnum::Warning, 'Wind direction unchanged for 6 hours'],
        ['CLOCK_RESYNC', null, ErrorSeverityEnum::Warning, 'Clock drifted more than 30 seconds, resynced'],
        ['BROWNOUT_RESET', null, ErrorSeverityEnum::Critical, 'Supply voltage dropped, device restarted'],
        ['BUFFER_FULL', null, ErrorSeverityEnum::Critical, 'Message buffer full, oldest readings dropped'],
    ];

    public function run(): void
    {
        $end = now()->getTimestamp();
        $start = now()->subDays(DeviceError::RETENTION_DAYS)->getTimestamp();

        $rows = [];

        foreach (Device::query()->pluck('id') as $deviceId) {
            for ($i = mt_rand(0, self::MAXIMUM_ERRORS_PER_DEVICE); $i > 0; $i--) {
                [$code, $sensor, $severity, $message] = self::ERRORS[array_rand(self::ERRORS)];
                $occurredAt = mt_rand($start, $end);

                $rows[] = [
                    'device_id' => $deviceId,
                    'occurred_at' => gmdate('Y-m-d H:i:s', $occurredAt),
                    'received_at' => gmdate('Y-m-d H:i:s', $occurredAt + mt_rand(0, 5)),
                    'severity' => $severity->value,
                    'code' => $code,
                    'sensor' => $sensor,
                    'message' => $message,
                ];
            }
        }

        // Ignore, not insert: two random times for one device can clash on (device_id, occurred_at, code).
        foreach (array_chunk($rows, self::INSERT_CHUNK_SIZE) as $chunk) {
            DeviceError::query()->insertOrIgnore($chunk);
        }
    }
}
