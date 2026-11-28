<?php

namespace App\Checks;

/**
 * Whether one message passed one check. A failure carries the measured value and the
 * threshold it broke, which the alert keeps.
 */
final readonly class CheckResult
{
    private function __construct(
        public bool $passed,
        public ?float $measuredValue = null,
        public ?float $threshold = null,
    ) {}

    public static function pass(): self
    {
        return new self(true);
    }

    public static function fail(float $measuredValue, float $threshold): self
    {
        return new self(false, $measuredValue, $threshold);
    }
}
