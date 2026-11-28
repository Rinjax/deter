<?php

namespace App\Mqtt\MessageParser;

use App\Enums\RejectionReasonEnum;

/**
 * A device message the listener dropped, and why. It is logged, not stored.
 */
final readonly class RejectedMessage
{
    /**
     * @param  string  $detail  Human-readable specifics for the log, e.g. "temp_c: must be between -90 and 60".
     */
    public function __construct(
        public RejectionReasonEnum $reason,
        public string $detail,
    ) {}
}
