<?php

use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageBuffer;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;

function bufferedMessage(MessageTypeEnum $type = MessageTypeEnum::Readings, int $deviceId = 1): IncomingMessage
{
    return new IncomingMessage(
        type: $type,
        deviceId: $deviceId,
        deviceIdentifier: 'ws-00001',
        occurredAt: CarbonImmutable::now(),
        receivedAt: CarbonImmutable::now(),
        values: ['temperature_celsius' => 21.4],
    );
}

test('a type is not due until its oldest message has waited a second', function () {
    $this->freezeTime();
    $buffer = new MessageBuffer;
    $buffer->add(bufferedMessage());

    expect($buffer->dueTypes())->toBe([]);

    $this->travel(1)->seconds();

    expect($buffer->dueTypes())->toBe([MessageTypeEnum::Readings]);
});

test('a type is due straight away once it has a full batch', function () {
    $this->freezeTime();
    $buffer = new MessageBuffer;

    foreach (range(1, MessageBuffer::BATCH_SIZE) as $deviceId) {
        $buffer->add(bufferedMessage(deviceId: $deviceId));
    }

    expect($buffer->dueTypes())->toBe([MessageTypeEnum::Readings]);
});

test('with all, every type with buffered messages is due', function () {
    $this->freezeTime();
    $buffer = new MessageBuffer;
    $buffer->add(bufferedMessage(MessageTypeEnum::Health));
    $buffer->add(bufferedMessage(MessageTypeEnum::Errors));

    expect($buffer->dueTypes(all: true))->toBe([MessageTypeEnum::Health, MessageTypeEnum::Errors]);
});

test('batches are at most the batch size, oldest first, and stay until removed', function () {
    $buffer = new MessageBuffer;

    foreach (range(1, MessageBuffer::BATCH_SIZE + 3) as $deviceId) {
        $buffer->add(bufferedMessage(deviceId: $deviceId));
    }

    $batch = $buffer->nextBatch(MessageTypeEnum::Readings);

    expect($batch)->toHaveCount(MessageBuffer::BATCH_SIZE)
        ->and($batch[0]->deviceId)->toBe(1)
        ->and($buffer->count())->toBe(MessageBuffer::BATCH_SIZE + 3);

    $buffer->remove(MessageTypeEnum::Readings, count($batch));

    expect($buffer->count())->toBe(3)
        ->and($buffer->nextBatch(MessageTypeEnum::Readings)[0]->deviceId)->toBe(MessageBuffer::BATCH_SIZE + 1);
});

test('when full, the oldest message is dropped to make room', function () {
    $buffer = new MessageBuffer;

    foreach (range(1, MessageBuffer::MAX_MESSAGES) as $deviceId) {
        expect($buffer->add(bufferedMessage(deviceId: $deviceId)))->toBeTrue();
    }

    expect($buffer->add(bufferedMessage(deviceId: MessageBuffer::MAX_MESSAGES + 1)))->toBeFalse()
        ->and($buffer->count())->toBe(MessageBuffer::MAX_MESSAGES)
        ->and($buffer->nextBatch(MessageTypeEnum::Readings)[0]->deviceId)->toBe(2);
});
