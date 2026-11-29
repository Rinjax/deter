<?php

namespace App\Actions\MqttIngest;

use App\Mqtt\MessageParser\IncomingMessage;

/**
 * One thing done with a batch of incoming messages, e.g. storing them or running the
 * checks. Which steps run for each message type, and in what order, is listed in
 * config/ingest.php.
 *
 * A failed batch is retried from its first step, so every step must be safe to run
 * again with the same messages.
 */
interface IngestStepInterface
{
    /**
     * @param  list<IncomingMessage>  $messages  All of one type, oldest first.
     */
    public function handle(array $messages): void;
}
