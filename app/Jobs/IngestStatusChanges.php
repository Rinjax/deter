<?php

namespace App\Jobs;

use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Applies a batch of online/offline status messages from the MQTT listener.
 */
class IngestStatusChanges implements ShouldQueue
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
