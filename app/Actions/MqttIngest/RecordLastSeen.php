<?php

namespace App\Actions\MqttIngest;

use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Support\Facades\Redis;

/**
 * Records when each device was last heard from, in a Redis sorted set:
 * member = devices.id, score = Unix time.
 *
 * Shared by every ingest job, since any message proves the device is alive. One
 * command per batch instead of an UPDATE on `devices` per message. A scheduled
 * command copies it to devices.last_seen_at, and the silent-device check reads it.
 *
 * Uses the listener's received time, not the device's `ts`: it's our own clock, so a
 * device with a wrong clock can't set a time in the future.
 */
class RecordLastSeen
{
    public const string KEY = 'devices:last_seen';

    /**
     * @param  list<IncomingMessage>  $messages
     */
    public function handle(array $messages): void
    {
        $lastSeen = [];

        foreach ($messages as $message) {
            $lastSeen[$message->deviceId] = max($lastSeen[$message->deviceId] ?? 0, $message->receivedAt->getTimestamp());
        }

        if ($lastSeen === []) {
            return;
        }

        // GT: only moves a score forward, so a retried or out-of-order batch can't set an older time.
        Redis::zadd(self::KEY, 'GT', $lastSeen);
    }
}
