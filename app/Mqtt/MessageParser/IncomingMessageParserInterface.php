<?php

namespace App\Mqtt\MessageParser;

use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Bind;

/**
 * Turns a raw MQTT message into an IncomingMessage, or says why it was rejected.
 *
 * The listener command depends on this interface, not on a class, so the parsing
 * can change without touching it (e.g. a new payload version). To switch
 * implementation, change the class in #[Bind].
 *
 * Not a singleton: the parser holds no state of its own.
 */
#[Bind(IncomingMessageParser::class)]
interface IncomingMessageParserInterface
{
    /**
     * @param  string  $topic  e.g. weather/v1/devices/ws-00042/readings
     * @param  string  $payload  The raw message body.
     * @param  CarbonImmutable  $receivedAt  When the listener received it.
     */
    public function parse(string $topic, string $payload, CarbonImmutable $receivedAt): IncomingMessage|RejectedMessage;
}
