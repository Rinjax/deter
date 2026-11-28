<?php

/*
| Thresholds for the checks run on incoming device messages. A failing check opens
| an alert; it resolves after `resolve_after_passes` passes in a row.
|
| Severity is one of: warning, error, critical.
*/
return [

    'resolve_after_passes' => (int) env('CHECKS_RESOLVE_AFTER_PASSES', 5),

    // Network delay: the listener received the message too long after the device's `ts`.
    'delivery_latency' => [
        'threshold_seconds' => (int) env('CHECKS_DELIVERY_LATENCY_SECONDS', 120),
        'severity' => 'warning',
    ],

    // The device's clock is ahead: its `ts` is later than when the listener received the message.
    'clock_skew' => [
        'tolerance_seconds' => (int) env('CHECKS_CLOCK_SKEW_SECONDS', 30),
        'severity' => 'warning',
    ],

];
