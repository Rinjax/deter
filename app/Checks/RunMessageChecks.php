<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Runs the checks enabled in config/checks.php on every message in a batch. Each check
 * only runs on the message types it lists; its severity comes from its config block.
 */
class RunMessageChecks
{
    /**
     * @param  list<IncomingMessage>  $messages
     * @return list<CheckOutcome> In the same order as the messages.
     */
    public function handle(array $messages): array
    {
        /** @var list<MessageCheckInterface> $checks */
        $checks = array_map(app(...), config('checks.enabled'));

        /** @var array<string, list<MessageCheckInterface>> $checksByType */
        $checksByType = [];
        $outcomes = [];

        foreach ($messages as $message) {
            $checksForType = $checksByType[$message->type->value] ??= array_values(array_filter(
                $checks,
                fn (MessageCheckInterface $check) => in_array($message->type, $check->messageTypes(), true),
            ));

            foreach ($checksForType as $check) {
                $result = $check->evaluate($message);

                if ($result === null) {
                    continue;
                }

                $outcomes[] = new CheckOutcome(
                    checkName: $check->name(),
                    severity: ErrorSeverityEnum::from(config("checks.{$check->name()}.severity")),
                    deviceId: $message->deviceId,
                    result: $result,
                    evaluatedAt: $message->receivedAt,
                );
            }
        }

        return $outcomes;
    }
}
