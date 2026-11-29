<?php

namespace App\Actions\MqttIngest;

use App\Models\Device;
use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Database\Eloquent\Builder;

/**
 * Copies each device's newest health report in the batch onto `devices`, unless the
 * device already holds a newer one. One UPDATE per device in the batch.
 *
 * Ordered by the device's `ts`, because "latest report" means the latest the device
 * took. A `ts` more than 5 minutes ahead is rejected by the listener, so a fast device
 * clock can hold the copy back by at most that long.
 *
 * Safe to repeat: the copy only moves forward, so a retried or late batch can't
 * overwrite a newer report.
 */
class CopyHealthReportsToDevices implements IngestStepInterface
{
    public function handle(array $messages): void
    {
        /** @var array<int, IncomingMessage> $latest */
        $latest = [];

        foreach ($messages as $message) {
            if (! isset($latest[$message->deviceId]) || $message->occurredAt > $latest[$message->deviceId]->occurredAt) {
                $latest[$message->deviceId] = $message;
            }
        }

        foreach ($latest as $deviceId => $message) {
            Device::query()
                ->whereKey($deviceId)
                ->where(fn (Builder $query) => $query
                    ->whereNull('health_reported_at')
                    ->orWhere('health_reported_at', '<', $message->occurredAt))
                ->update([
                    ...$message->values,
                    'health_reported_at' => $message->occurredAt,
                ]);
        }
    }
}
