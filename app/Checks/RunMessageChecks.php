<?php

namespace App\Checks;

use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Runs every message check that applies to each message in a batch.
 */
class RunMessageChecks
{
    /**
     * To add a check, write a MessageCheck class and list it here.
     *
     * @var list<class-string<MessageCheck>>
     */
    private const array CHECKS = [
        DeliveryLatencyCheck::class,
        ClockSkewCheck::class,
    ];

    /**
     * @param  list<IncomingMessage>  $messages
     * @return list<CheckOutcome> In the same order as the messages.
     */
    public function handle(array $messages): array
    {
        $checks = array_map(app(...), self::CHECKS);
        $outcomes = [];

        foreach ($messages as $message) {
            foreach ($checks as $check) {
                if ($check->appliesTo($message->type)) {
                    $outcomes[] = new CheckOutcome(
                        checkName: $check->name(),
                        severity: $check->severity(),
                        deviceId: $message->deviceId,
                        result: $check->evaluate($message),
                        evaluatedAt: $message->receivedAt,
                    );
                }
            }
        }

        return $outcomes;
    }
}
