<?php

namespace App\Jobs;

use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Stores a batch of device health reports (battery, signal, uptime) from the MQTT listener.
 */
class IngestHealthReports implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<IncomingMessage>  $messages
     */
    public function __construct(public array $messages) {}

    public function handle(): void
    {
        // todo
    }
}
