<?php

namespace App\Jobs;

use App\Actions\MqttIngest\IngestStepInterface;
use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use InvalidArgumentException;

/**
 * Handles a batch of one type of message from the MQTT listener, by running that
 * type's steps from config/ingest.php in order (store, record last seen, run checks).
 *
 * A retry runs every step again, which is fine because each step is safe to repeat.
 */
#[Tries(5)]
#[Backoff(1, 5, 15, 60)]
class IngestMessages implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<IncomingMessage>  $messages  All of $type, oldest first.
     */
    public function __construct(
        public MessageTypeEnum $type,
        public array $messages,
    ) {}

    public function handle(): void
    {
        foreach ($this->steps() as $step) {
            $step->handle($this->messages);
        }
    }

    /**
     * @return list<IngestStepInterface>
     */
    private function steps(): array
    {
        $steps = config("ingest.steps.{$this->type->value}");

        if (! is_array($steps)) {
            throw new InvalidArgumentException("config/ingest.php has no steps for {$this->type->value} messages.");
        }

        return array_map(app(...), $steps);
    }
}
