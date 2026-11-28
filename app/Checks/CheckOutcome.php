<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use Carbon\CarbonImmutable;

/**
 * One check's result for one device at one moment: what the alert engine applies.
 */
final readonly class CheckOutcome
{
    /**
     * @param  int|null  $deviceId  devices.id, or null for a system check.
     * @param  CarbonImmutable  $evaluatedAt  The listener's received time of the message, never the device's `ts`.
     */
    public function __construct(
        public string $checkName,
        public ErrorSeverityEnum $severity,
        public ?int $deviceId,
        public CheckResult $result,
        public CarbonImmutable $evaluatedAt,
    ) {}
}
