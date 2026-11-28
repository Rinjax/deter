<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Fails when a health report's signal strength (RSSI) is below the threshold. dBm is
 * negative, so lower is weaker: -110 is weaker than -100. Skipped when the report has
 * no signal value.
 */
class WeakSignalCheck implements MessageCheckInterface
{
    public function name(): string
    {
        return 'weak_signal';
    }

    public function severity(): ErrorSeverityEnum
    {
        return ErrorSeverityEnum::from(config('checks.weak_signal.severity'));
    }

    public function evaluate(IncomingMessage $message): ?CheckResult
    {
        $rssi = $message->values['rssi_dbm'] ?? null;

        if ($rssi === null) {
            return null;
        }

        $threshold = (float) config('checks.weak_signal.threshold_dbm');

        return $rssi < $threshold
            ? CheckResult::fail((float) $rssi, $threshold)
            : CheckResult::pass();
    }
}
