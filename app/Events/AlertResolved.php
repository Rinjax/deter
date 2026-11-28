<?php

namespace App\Events;

use App\Models\Alert;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An alert was resolved. Broadcast on the public `alerts` channel as `alert.resolved`,
 * for live front ends. The alerts table remains the record.
 *
 * Queued, so a slow broadcaster never holds up an ingest job.
 */
class AlertResolved implements ShouldBroadcast
{
    use AlertBroadcast, Dispatchable, SerializesModels;

    public function __construct(public Alert $alert) {}

    public function broadcastOn(): Channel
    {
        return new Channel('alerts');
    }

    public function broadcastAs(): string
    {
        return 'alert.resolved';
    }
}
