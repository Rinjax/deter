<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Fails when a message arrived too long after the device's `ts`: a slow network.
 *
 * The listener stamps the received time before doing anything else, so this measures
 * the network, not our own processing (that's the queue-lag check). A device clock that
 * is wrong also shows up here, since it can't be told apart from a slow network.
 */
class DeliveryLatencyCheck implements MessageCheck
{
    public function name(): string
    {
        return 'delivery_latency';
    }

    public function severity(): ErrorSeverityEnum
    {
        return ErrorSeverityEnum::from(config('checks.delivery_latency.severity'));
    }

    public function appliesTo(MessageTypeEnum $type): bool
    {
        return true;
    }

    public function evaluate(IncomingMessage $message): CheckResult
    {
        $threshold = (float) config('checks.delivery_latency.threshold_seconds');

        // An offline status has no `ts`, so its time is the received time: 0 seconds, always a pass.
        $latencySeconds = $message->occurredAt->diffInSeconds($message->receivedAt);

        return $latencySeconds > $threshold
            ? CheckResult::fail(round($latencySeconds, 2), $threshold)
            : CheckResult::pass();
    }
}
