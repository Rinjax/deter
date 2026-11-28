<?php

namespace App\Jobs;

use App\Actions\MqttIngest\ApplyCheckOutcomes;
use App\Actions\MqttIngest\RecordLastSeen;
use App\Checks\RunMessageChecks;
use App\Models\Reading;
use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/**
 * Stores a batch of weather readings from the MQTT listener, records when each device
 * was last seen, then runs the message checks and updates alerts.
 *
 * Safe to run more than once with the same batch (a retry, or a message the broker
 * delivered twice): rows are keyed by (device_id, recorded_at), and insertOrIgnore
 * keeps the first copy and skips the rest. A reading for a device deleted since the
 * listener accepted it is skipped the same way, by the foreign key. The last-seen and
 * alert updates are also safe to repeat (see their classes).
 */
#[Tries(5)]
#[Backoff(1, 5, 15, 60)]
class IngestReadings implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<IncomingMessage>  $messages
     */
    public function __construct(public array $messages) {}

    public function handle(RecordLastSeen $recordLastSeen, RunMessageChecks $runMessageChecks, ApplyCheckOutcomes $applyCheckOutcomes): void
    {
        // Messages with a `ts` too far in the future are only here for the clock-skew check, not to be stored.
        $rows = [];

        foreach ($this->messages as $message) {
            if ($message->shouldStore) {
                $rows[] = [
                    'device_id' => $message->deviceId,
                    'recorded_at' => $message->occurredAt,
                    'received_at' => $message->receivedAt,
                    ...$message->values,
                ];
            }
        }

        if ($rows !== []) {
            Reading::query()->insertOrIgnore($rows);
        }

        $recordLastSeen->handle($this->messages);

        // Every message is checked, including ones not stored: that's how a far-ahead clock is caught.
        $applyCheckOutcomes->handle($runMessageChecks->handle($this->messages));
    }
}
