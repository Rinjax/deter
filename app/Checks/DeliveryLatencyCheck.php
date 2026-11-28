<?php

namespace App\Checks;

use App\Enums\MessageTypeEnum;

/**
 * Fails when a message arrived too long after the device's `ts`: a slow network.
 *
 * The listener stamps the received time before doing anything else, so this measures
 * the network, not our own processing (that's the queue-lag check). A device clock that
 * is wrong also shows up here, since it can't be told apart from a slow network.
 */
class DeliveryLatencyCheck implements MessageCheckInterface
{
    public function name(): string
    {
        return 'delivery_latency';
    }

    public function messageTypes(): array
    {
        return MessageTypeEnum::cases();
    }

    public function evaluate(CheckContext $context): CheckResult
    {
        $threshold = (float) config('checks.delivery_latency.threshold_seconds');

        // An offline status has no `ts`, so its time is the received time: 0 seconds, always a pass.
        $latencySeconds = $context->message->occurredAt->diffInSeconds($context->message->receivedAt);

        return $latencySeconds > $threshold
            ? CheckResult::fail(round($latencySeconds, 2), $threshold)
            : CheckResult::pass();
    }
}
