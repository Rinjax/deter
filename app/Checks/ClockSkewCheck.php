<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Fails when the device's clock is ahead: its `ts` is later than when we received the message.
 *
 * The mirror image of delivery latency. A clock that is behind can't be detected,
 * because it looks the same as a slow network.
 */
class ClockSkewCheck implements MessageCheck
{
    public function name(): string
    {
        return 'clock_skew';
    }

    public function severity(): ErrorSeverityEnum
    {
        return ErrorSeverityEnum::from(config('checks.clock_skew.severity'));
    }

    public function appliesTo(MessageTypeEnum $type): bool
    {
        return true;
    }

    public function evaluate(IncomingMessage $message): CheckResult
    {
        $tolerance = (float) config('checks.clock_skew.tolerance_seconds');

        $aheadSeconds = $message->receivedAt->diffInSeconds($message->occurredAt);

        return $aheadSeconds > $tolerance
            ? CheckResult::fail(round($aheadSeconds, 2), $tolerance)
            : CheckResult::pass();
    }
}
