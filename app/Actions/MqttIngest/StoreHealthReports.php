<?php

namespace App\Actions\MqttIngest;

use App\Models\DeviceHealthReport;
use App\Mqtt\MessageParser\IncomingMessage;

/**
 * Stores device health reports (battery, signal, firmware, uptime), one query per batch.
 *
 * Safe to repeat: reports are keyed by (device_id, reported_at), and insertOrIgnore
 * keeps the first copy.
 */
class StoreHealthReports implements IngestStepInterface
{
    public function handle(array $messages): void
    {
        // insertOrIgnore could potentially ignore more than just duplicates if payloads aren't
        // correct, but they should have been validated before reaching here anyway.
        DeviceHealthReport::query()->insertOrIgnore(array_map(fn (IncomingMessage $message) => [
            'device_id' => $message->deviceId,
            'reported_at' => $message->occurredAt,
            'received_at' => $message->receivedAt,
            ...$message->values,
        ], $messages));
    }
}
