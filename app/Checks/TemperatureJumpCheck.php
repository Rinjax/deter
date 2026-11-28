<?php

namespace App\Checks;

use App\Enums\MessageTypeEnum;

/**
 * Fails when a reading's temperature differs from the device's previous reading by more
 * than the threshold, up or down: weather doesn't change that fast, so it's most likely
 * a faulty or disturbed sensor. The failure records the size of the jump.
 *
 * Skipped when either reading has no temperature, or the device has no earlier reading.
 * A device back after a long gap is compared with its last reading however old it is.
 */
class TemperatureJumpCheck implements MessageCheckInterface
{
    public function name(): string
    {
        return 'temperature_jump';
    }

    public function messageTypes(): array
    {
        return [MessageTypeEnum::Readings];
    }

    public function evaluate(CheckContext $context): ?CheckResult
    {
        $temperature = $context->message->values['temperature_celsius'] ?? null;
        $previous = $context->previousReadings()->first()?->temperature_celsius;

        if ($temperature === null || $previous === null) {
            return null;
        }

        $threshold = (float) config('checks.temperature_jump.threshold_celsius');
        $jump = round(abs($temperature - $previous), 1);

        return $jump > $threshold
            ? CheckResult::fail($jump, $threshold)
            : CheckResult::pass();
    }
}
