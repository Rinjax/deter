<?php

namespace App\Mqtt;

use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;

/**
 * Holds accepted messages per type until they are handed to a queued job.
 *
 * Batching means one job per type for up to 500 messages, instead of one job per message.
 * A type is due when it has a full batch, or its oldest message has waited a second.
 *
 * Messages are only removed once their job is dispatched, so if Redis is down they stay
 * here and go out on a later tick. The cap stops an outage from using up the memory.
 */
final class MessageBuffer
{
    public const int BATCH_SIZE = 500;

    public const int MAX_WAIT_SECONDS = 1;

    /**
     * Per type. Past this, the oldest message is dropped to make room.
     */
    public const int MAX_MESSAGES = 10_000;

    /**
     * Oldest first.
     *
     * @var array<string, list<IncomingMessage>>
     */
    private array $messages = [];

    /**
     * @return bool False if the buffer was full and the oldest message was dropped.
     */
    public function add(IncomingMessage $message): bool
    {
        $type = $message->type->value;
        $this->messages[$type][] = $message;

        if (count($this->messages[$type]) > self::MAX_MESSAGES) {
            array_shift($this->messages[$type]);

            return false;
        }

        return true;
    }

    /**
     * The types with a batch ready. With $all, every type that has anything buffered (used on shutdown).
     *
     * @return list<MessageTypeEnum>
     */
    public function dueTypes(bool $all = false): array
    {
        $waitedSince = CarbonImmutable::now()->subSeconds(self::MAX_WAIT_SECONDS);
        $due = [];

        foreach ($this->messages as $type => $messages) {
            if ($messages === []) {
                continue;
            }

            if ($all || count($messages) >= self::BATCH_SIZE || $messages[0]->receivedAt <= $waitedSince) {
                $due[] = MessageTypeEnum::from($type);
            }
        }

        return $due;
    }

    /**
     * The next batch for a type, oldest first. It stays buffered until remove() is called.
     *
     * @return list<IncomingMessage>
     */
    public function nextBatch(MessageTypeEnum $type): array
    {
        return array_slice($this->messages[$type->value] ?? [], 0, self::BATCH_SIZE);
    }

    /**
     * Removes the oldest $count messages of a type, once their batch has been dispatched.
     */
    public function remove(MessageTypeEnum $type, int $count): void
    {
        $this->messages[$type->value] = array_slice($this->messages[$type->value] ?? [], $count);
    }

    public function count(): int
    {
        return array_sum(array_map(count(...), $this->messages));
    }
}
