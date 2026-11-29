<?php

namespace App\Actions\MqttIngest;

use App\Models\Reading;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Stores weather readings, one query per batch.
 *
 * Safe to repeat (a retry, or a message the broker delivered twice): rows are keyed by
 * (device_id, recorded_at), and insertOrIgnore keeps the first copy and skips the rest.
 * A reading for a device deleted since the listener accepted it is skipped the same
 * way, by the foreign key.
 */
class StoreReadings implements IngestStepInterface
{
    public function handle(array $messages): void
    {
        // insertOrIgnore could potentially ignore more than just duplicates if payloads aren't
        // correct, but they should have been validated before reaching here anyway.
        Reading::query()->insertOrIgnore(array_map(fn (IncomingMessage $message) => [
            'device_id' => $message->deviceId,
            'recorded_at' => $message->occurredAt,
            'received_at' => $message->receivedAt,
            ...$message->values,
        ], $messages));
    }
}
