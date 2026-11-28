<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Fails when a health report's firmware is older than the minimum version, compared as
 * version numbers (1.10.0 is newer than 1.4.2). Skipped when the report has no firmware.
 *
 * The failure records no value or threshold: those are numbers, and a version isn't one.
 * The device's own firmware shows which version it's on.
 */
class OldFirmwareCheck implements MessageCheckInterface
{
    public function name(): string
    {
        return 'old_firmware';
    }

    public function severity(): ErrorSeverityEnum
    {
        return ErrorSeverityEnum::from(config('checks.old_firmware.severity'));
    }

    public function evaluate(IncomingMessage $message): ?CheckResult
    {
        $firmware = $message->values['firmware'] ?? null;

        if ($firmware === null) {
            return null;
        }

        return version_compare($firmware, config('checks.old_firmware.minimum_version'), '<')
            ? CheckResult::fail()
            : CheckResult::pass();
    }
}
