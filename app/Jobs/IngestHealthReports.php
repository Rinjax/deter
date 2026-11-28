<?php

namespace App\Jobs;

use App\Actions\MqttIngest\ApplyCheckOutcomes;
use App\Actions\MqttIngest\RecordLastSeen;
use App\Checks\RunMessageChecks;
use App\Models\Device;
use App\Models\DeviceHealthReport;
use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/**
 * Stores a batch of device health reports (battery, signal, firmware, uptime) from the
 * MQTT listener, copies each device's latest report onto `devices`, records when each
 * device was last seen, then runs the message checks and updates alerts.
 *
 * Safe to run more than once with the same batch: reports are keyed by
 * (device_id, reported_at) and insertOrIgnore keeps the first copy. The device copy
 * only moves forward (see updateDevices), so a retried or late batch can't overwrite
 * a newer report.
 */
#[Tries(5)]
#[Backoff(1, 5, 15, 60)]
class IngestHealthReports implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<IncomingMessage>  $messages
     */
    public function __construct(public array $messages) {}

    public function handle(RecordLastSeen $recordLastSeen, RunMessageChecks $runMessageChecks, ApplyCheckOutcomes $applyCheckOutcomes): void
    {
        DeviceHealthReport::query()->insertOrIgnore(array_map(fn (IncomingMessage $message) => [
            'device_id' => $message->deviceId,
            'reported_at' => $message->occurredAt,
            'received_at' => $message->receivedAt,
            ...$message->values,
        ], $this->messages));

        $this->updateDevices();

        $recordLastSeen->handle($this->messages);

        $applyCheckOutcomes->handle($runMessageChecks->handle($this->messages));
    }

    /**
     * Copies each device's newest report in the batch onto `devices`, unless the device
     * already holds a newer one. One UPDATE per device in the batch.
     *
     * Ordered by the device's `ts`, because "latest report" means the latest the device
     * took. A `ts` more than 5 minutes ahead is rejected by the listener, so a fast
     * device clock can hold the copy back by at most that long.
     */
    private function updateDevices(): void
    {
        /** @var array<int, IncomingMessage> $latest */
        $latest = [];

        foreach ($this->messages as $message) {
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
