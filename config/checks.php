<?php

use App\Checks\DeliveryLatencyCheck;
use App\Checks\LowBatteryCheck;
use App\Checks\OldFirmwareCheck;
use App\Checks\TemperatureJumpCheck;
use App\Checks\WeakSignalCheck;

/*
| Settings for the checks run on incoming device messages. A failing check opens
| an alert; it resolves after that check's `resolve_after_passes` passes in a row.
|
| Each check has its own block, keyed by its name (alerts.check_name). Severity is
| one of: warning, error, critical.
*/
return [

    // The checks run on incoming messages, in this order. Each one says which message
    // types it runs on. To add a check, write a MessageCheckInterface class and list it here.
    'enabled' => [
        DeliveryLatencyCheck::class,
        LowBatteryCheck::class,
        WeakSignalCheck::class,
        OldFirmwareCheck::class,
        TemperatureJumpCheck::class,
    ],

    // Used by any check whose block doesn't set its own.
    'resolve_after_passes' => (int) env('CHECKS_RESOLVE_AFTER_PASSES', 5),

    // Network delay: the listener received the message too long after the device's `ts`.
    'delivery_latency' => [
        'threshold_seconds' => (int) env('CHECKS_DELIVERY_LATENCY_SECONDS', 120),
        'severity' => env('CHECKS_DELIVERY_LATENCY_SEVERITY', 'warning'),
        // Readings arrive every 60s, so 5 passes is about 5 minutes.
        'resolve_after_passes' => (int) env('CHECKS_DELIVERY_LATENCY_RESOLVE_AFTER_PASSES', 5),
    ],

    // Health reports only. Battery below this percentage.
    'low_battery' => [
        'threshold_percent' => (int) env('CHECKS_LOW_BATTERY_PERCENT', 20),
        'severity' => env('CHECKS_LOW_BATTERY_SEVERITY', 'warning'),
        // Health reports arrive every 15 minutes, so 1 pass is the next healthy report.
        'resolve_after_passes' => (int) env('CHECKS_LOW_BATTERY_RESOLVE_AFTER_PASSES', 1),
    ],

    // Health reports only. Signal (RSSI) below this, in dBm. Lower is weaker.
    'weak_signal' => [
        'threshold_dbm' => (int) env('CHECKS_WEAK_SIGNAL_DBM', -100),
        'severity' => env('CHECKS_WEAK_SIGNAL_SEVERITY', 'warning'),
        // Health reports arrive every 15 minutes, so 2 passes is about 30 minutes.
        'resolve_after_passes' => (int) env('CHECKS_WEAK_SIGNAL_RESOLVE_AFTER_PASSES', 2),
    ],

    // Health reports only. Firmware older than this version, compared as version numbers.
    'old_firmware' => [
        'minimum_version' => env('CHECKS_OLD_FIRMWARE_MINIMUM_VERSION', '1.4.0'),
        'severity' => env('CHECKS_OLD_FIRMWARE_SEVERITY', 'warning'),
        // The next health report after an update shows the new version, so 1 pass is enough.
        'resolve_after_passes' => (int) env('CHECKS_OLD_FIRMWARE_RESOLVE_AFTER_PASSES', 1),
    ],

    // Readings only. Temperature changed by more than this since the device's previous
    // reading, up or down, e.g. 18°C then 29°C.
    'temperature_jump' => [
        'threshold_celsius' => (float) env('CHECKS_TEMPERATURE_JUMP_CELSIUS', 10),
        'severity' => env('CHECKS_TEMPERATURE_JUMP_SEVERITY', 'warning'),
        // Readings arrive every 60s, so 5 passes is about 5 minutes of steady readings.
        'resolve_after_passes' => (int) env('CHECKS_TEMPERATURE_JUMP_RESOLVE_AFTER_PASSES', 5),
    ],
];
