<?php

namespace App\Actions\MqttIngest;

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sets each device online or offline from its status messages: `status`,
 * `status_session` and `status_changed_at` on `devices`. One UPDATE per message, in
 * the order received; status messages only come on connect and disconnect, so a batch
 * of them is small.
 *
 * - online: the device connected and picked a new session. Applied unless the device
 *   already holds a newer status change.
 * - offline: the broker published the device's last will. Only applied if it is for
 *   the device's current session, so the old connection's will, arriving after a quick
 *   reconnect's `online`, can't mark a live device offline.
 *
 * Safe to repeat: applying the same message twice sets the same values.
 *
 * An `online` has the device's `ts` but an `offline` has our received time (a will is
 * fixed at connect time, so it has no `ts`). A device clock running ahead can therefore
 * make its own will look older than its `online`, and the will is ignored. The listener
 * rejects a `ts` more than 5 minutes ahead, which limits how far.
 */
class ApplyStatusChanges implements IngestStepInterface
{
    public function handle(array $messages): void
    {
        foreach ($messages as $message) {
            $status = DeviceStatusEnum::from($message->values['status']);

            Device::query()
                ->whereKey($message->deviceId)
                ->where(fn (Builder $query) => $query
                    ->whereNull('status_changed_at')
                    ->orWhere('status_changed_at', '<=', $message->occurredAt))
                ->when($status === DeviceStatusEnum::Offline, fn (Builder $query) => $query
                    ->where('status_session', $message->values['status_session']))
                ->update([
                    'status' => $status,
                    'status_session' => $message->values['status_session'],
                    'status_changed_at' => $message->occurredAt,
                ]);
        }
    }
}
