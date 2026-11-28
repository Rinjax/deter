<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * A check run on each incoming message, inside the ingest jobs. Which message types
 * a check runs on is listed in RunMessageChecks.
 */
interface MessageCheckInterface
{
    /**
     * Stored as alerts.check_name, e.g. 'delivery_latency'.
     */
    public function name(): string;

    public function severity(): ErrorSeverityEnum;

    /**
     * Null when the message has nothing to check, e.g. no battery_percent from a mains-powered
     * station. A skip neither opens nor resolves an alert.
     */
    public function evaluate(IncomingMessage $message): ?CheckResult;
}
