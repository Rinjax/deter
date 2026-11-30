<?php

namespace App\Support;

/**
 * Badge colour for a device's battery level, signal strength and firmware: red where the
 * check fails (the thresholds in config/checks.php), green otherwise. Battery and signal
 * also go yellow when getting close. The colours are Flux badge colours.
 */
final class DeviceHealthColour
{
    /** Battery below this is getting low, but not yet failing the low battery check. */
    private const BATTERY_FAIR_BELOW_PERCENT = 50;

    /** Signal below this is getting weak, but not yet failing the weak signal check. */
    private const SIGNAL_FAIR_BELOW_DBM = -85;

    public static function battery(int $percent): string
    {
        return match (true) {
            $percent < (int) config('checks.low_battery.threshold_percent') => 'red',
            $percent < self::BATTERY_FAIR_BELOW_PERCENT => 'yellow',
            default => 'green',
        };
    }

    public static function signal(int $dbm): string
    {
        return match (true) {
            $dbm < (int) config('checks.weak_signal.threshold_dbm') => 'red',
            $dbm < self::SIGNAL_FAIR_BELOW_DBM => 'yellow',
            default => 'green',
        };
    }

    /**
     * Red when older than the old firmware check's minimum version, compared as version numbers.
     */
    public static function firmware(string $version): string
    {
        return version_compare($version, config('checks.old_firmware.minimum_version'), '<') ? 'red' : 'green';
    }
}
