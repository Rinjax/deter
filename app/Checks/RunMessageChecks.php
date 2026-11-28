<?php

namespace App\Checks;

use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Runs the checks listed for each message's type, for every message in a batch.
 */
class RunMessageChecks
{
    /**
     * The checks run on each message type. To add a check, write a MessageCheck class
     * and list it under the types whose messages carry what it checks. Every type is
     * listed, even with no checks, so a new message type has to be added here.
     *
     * @var array<string, list<class-string<MessageCheckInterface>>>
     */
    private const array CHECKS = [
        MessageTypeEnum::Readings->value => [
            DeliveryLatencyCheck::class,
        ],
        MessageTypeEnum::Status->value => [
            DeliveryLatencyCheck::class,
        ],
        MessageTypeEnum::Health->value => [
            DeliveryLatencyCheck::class,
            LowBatteryCheck::class,
            WeakSignalCheck::class,
            OldFirmwareCheck::class,
        ],
        MessageTypeEnum::Errors->value => [
            DeliveryLatencyCheck::class,
        ],
    ];

    /**
     * @param  list<IncomingMessage>  $messages
     * @return list<CheckOutcome> In the same order as the messages.
     */
    public function handle(array $messages): array
    {
        /** @var array<string, list<MessageCheckInterface>> $checksByType */
        $checksByType = [];
        $outcomes = [];

        foreach ($messages as $message) {
            $checks = $checksByType[$message->type->value] ??= array_map(app(...), self::CHECKS[$message->type->value]);

            foreach ($checks as $check) {
                $result = $check->evaluate($message);

                if ($result === null) {
                    continue;
                }

                $outcomes[] = new CheckOutcome(
                    checkName: $check->name(),
                    severity: $check->severity(),
                    deviceId: $message->deviceId,
                    result: $result,
                    evaluatedAt: $message->receivedAt,
                );
            }
        }

        return $outcomes;
    }
}
