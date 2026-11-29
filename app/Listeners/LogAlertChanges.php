<?php

namespace App\Listeners;

use App\Events\AlertOpenedEvent;
use App\Events\AlertResolvedEvent;
use Illuminate\Support\Facades\Log;

/**
 * Writes opened and resolved alerts to the `alerts` log channel. Opened alerts log at the
 * alert's severity, so a critical alert is a critical log line.
 *
 * Found by Laravel's event discovery from the handle methods' types. Another reaction to
 * an alert, such as a notification, is another listener next to this one.
 */
class LogAlertChanges
{
    public function handleOpened(AlertOpenedEvent $event): void
    {
        Log::channel('alerts')->log($event->alert->severity->value, 'Alert opened.', [
            'alert_id' => $event->alert->id,
            'check' => $event->alert->check_name,
            'device_id' => $event->alert->device_id,
            'measured_value' => $event->alert->measured_value,
            'threshold' => $event->alert->threshold,
        ]);
    }

    public function handleResolved(AlertResolvedEvent $event): void
    {
        Log::channel('alerts')->info('Alert resolved.', [
            'alert_id' => $event->alert->id,
            'check' => $event->alert->check_name,
            'device_id' => $event->alert->device_id,
            'failure_count' => $event->alert->failure_count,
        ]);
    }
}
