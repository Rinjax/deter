<?php

namespace App\Actions\MqttIngest;

use App\Models\DeviceError;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Stores the errors devices report about themselves (a failed sensor, a reboot reason),
 * one query per batch.
 *
 * Safe to repeat: errors are keyed by (device_id, occurred_at, code), and
 * insertOrIgnore keeps the first copy.
 */
class StoreDeviceErrors implements IngestStepInterface
{
    public function handle(array $messages): void
    {
        // insertOrIgnore could potentially ignore more than just duplicates if payloads aren't
        // correct, but they should have been validated before reaching here anyway.
        DeviceError::query()->insertOrIgnore(array_map(fn (IncomingMessage $message) => [
            'device_id' => $message->deviceId,
            'occurred_at' => $message->occurredAt,
            'received_at' => $message->receivedAt,
            ...$message->values,
        ], $messages));
    }
}
