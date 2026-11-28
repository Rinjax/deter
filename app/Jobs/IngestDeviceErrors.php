<?php

namespace App\Jobs;

use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Stores a batch of device error reports from the MQTT listener.
 */
class IngestDeviceErrors implements ShouldQueue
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
