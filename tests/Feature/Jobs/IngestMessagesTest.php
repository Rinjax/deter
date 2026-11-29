<?php

use App\Actions\MqttIngest\IngestStepInterface;
use App\Enums\MessageTypeEnum;
use App\Jobs\IngestMessages;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;

test('every message type has a list of steps, and each one is a step', function (MessageTypeEnum $type) {
    $steps = config("ingest.steps.{$type->value}");

    expect($steps)->toBeArray();

    foreach ($steps as $step) {
        expect(is_subclass_of($step, IngestStepInterface::class))->toBeTrue();
    }
})->with(MessageTypeEnum::cases());

test('runs the steps for its message type, in order, with the whole batch', function () {
    $ran = [];

    $step = function (string $name) use (&$ran): IngestStepInterface {
        return new class($ran, $name) implements IngestStepInterface
        {
            public function __construct(private array &$ran, private string $name) {}

            public function handle(array $messages): void
            {
                $this->ran[] = [$this->name, count($messages)];
            }
        };
    };

    app()->instance('first-step', $step('first'));
    app()->instance('second-step', $step('second'));
    config(['ingest.steps.readings' => ['first-step', 'second-step']]);

    $message = new IncomingMessage(
        type: MessageTypeEnum::Readings,
        deviceId: 1,
        deviceIdentifier: 'ws-00001',
        occurredAt: CarbonImmutable::now(),
        receivedAt: CarbonImmutable::now(),
        values: [],
    );

    (new IngestMessages(MessageTypeEnum::Readings, [$message, $message]))->handle();

    expect($ran)->toBe([['first', 2], ['second', 2]]);
});

test('a message type with no steps configured fails loudly', function () {
    config(['ingest.steps.readings' => null]);

    (new IngestMessages(MessageTypeEnum::Readings, []))->handle();
})->throws(InvalidArgumentException::class, 'config/ingest.php has no steps for readings messages.');
