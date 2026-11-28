<?php

namespace App\Checks;

use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * A check run on each incoming message, inside the ingest jobs. To add one, write a
 * class that implements this and list it under `enabled` in config/checks.php. Its
 * settings go in a block in that file keyed by its name, with at least a `severity`.
 */
interface MessageCheckInterface
{
    /**
     * Stored as alerts.check_name, e.g. 'delivery_latency', and the key of the check's
     * block in config/checks.php.
     */
    public function name(): string;

    /**
     * The message types this check runs on: the ones whose messages carry what it checks.
     *
     * @return list<MessageTypeEnum>
     */
    public function messageTypes(): array;

    /**
     * Null when the message has nothing to check, e.g. no battery_percent from a mains-powered
     * station. A skip neither opens nor resolves an alert.
     */
    public function evaluate(IncomingMessage $message): ?CheckResult;
}
