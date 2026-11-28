<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Fails when a health report's battery is below the threshold. Skipped when the report
 * has no battery level, e.g. a mains-powered station.
 */
class LowBatteryCheck implements MessageCheckInterface
{
    public function name(): string
    {
        return 'low_battery';
    }

    public function severity(): ErrorSeverityEnum
    {
        return ErrorSeverityEnum::from(config('checks.low_battery.severity'));
    }

    public function evaluate(IncomingMessage $message): ?CheckResult
    {
        $battery = $message->values['battery_percent'] ?? null;

        if ($battery === null) {
            return null;
        }

        $threshold = (float) config('checks.low_battery.threshold_percent');

        return $battery < $threshold
            ? CheckResult::fail((float) $battery, $threshold)
            : CheckResult::pass();
    }
}
