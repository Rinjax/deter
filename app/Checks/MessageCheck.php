<?php

namespace App\Checks;

use App\Enums\ErrorSeverityEnum;
use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * A check run on each incoming message, inside the ingest jobs.
 */
interface MessageCheck
{
    /**
     * Stored as alerts.check_name, e.g. 'delivery_latency'.
     */
    public function name(): string;

    public function severity(): ErrorSeverityEnum;

    public function appliesTo(MessageTypeEnum $type): bool;

    public function evaluate(IncomingMessage $message): CheckResult;
}
