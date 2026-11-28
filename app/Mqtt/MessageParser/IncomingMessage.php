<?php

namespace App\Mqtt\MessageParser;

use App\Enums\MessageTypeEnum;
use Carbon\CarbonImmutable;

/**
 * A device message that passed the listener's checks, ready to be batched into a job.
 *
 * `values` already uses database column names (temperature_celsius, not temp_c),
 * so nothing after the parser needs to know the abbreviated payload keys.
 */
final readonly class IncomingMessage
{
    /**
     * @param  int  $deviceId  devices.id, from the known-device map.
     * @param  string  $deviceIdentifier  The device ID from the topic, e.g. 'ws-00042'. For logs.
     * @param  CarbonImmutable  $occurredAt  The device's `ts`. For an `offline` status (a last will, which has no `ts`), the received time.
     * @param  CarbonImmutable  $receivedAt  When the listener received it, to the millisecond.
     * @param  array<string, int|float|string|null>  $values  Column name => value. Only the fields the device sent.
     * @param  bool  $shouldStore  False for a message whose `ts` is too far in the future: it is only passed on so the clock-skew check sees it.
     */
    public function __construct(
        public MessageTypeEnum $type,
        public int $deviceId,
        public string $deviceIdentifier,
        public CarbonImmutable $occurredAt,
        public CarbonImmutable $receivedAt,
        public array $values,
        public bool $shouldStore = true,
    ) {}
}
