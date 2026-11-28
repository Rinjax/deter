<?php

namespace App\Events;

use App\Models\Alert;

/**
 * The payload both alert events broadcast: enough for a front end to show or remove
 * the alert without another request.
 *
 * @property Alert $alert
 */
trait AlertBroadcastTrait
{
    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $device = $this->alert->device;

        return [
            'id' => $this->alert->id,
            'check_name' => $this->alert->check_name,
            'severity' => $this->alert->severity->value,
            'status' => $this->alert->status->value,
            'device' => $device === null ? null : [
                'device_id' => $device->device_id,
                'name' => $device->name,
            ],
            'measured_value' => $this->alert->measured_value,
            'threshold' => $this->alert->threshold,
            'opened_at' => $this->alert->opened_at->toIso8601String(),
            'resolved_at' => $this->alert->resolved_at?->toIso8601String(),
        ];
    }
}
