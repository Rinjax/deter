<?php

use App\Checks\ClockSkewCheck;
use App\Checks\DeliveryLatencyCheck;
use App\Enums\MessageTypeEnum;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;

/**
 * A message received now, whose device `ts` is $secondsAgo before that (negative = ahead).
 */
function messageSentSecondsAgo(float $secondsAgo): IncomingMessage
{
    $receivedAt = CarbonImmutable::parse('2026-11-28 12:00:00.500');

    return new IncomingMessage(
        type: MessageTypeEnum::Readings,
        deviceId: 1,
        deviceIdentifier: 'ws-00001',
        occurredAt: $receivedAt->subMilliseconds((int) ($secondsAgo * 1000)),
        receivedAt: $receivedAt,
        values: [],
    );
}

test('delivery latency fails only above its threshold', function (float $secondsAgo, bool $passes) {
    config(['checks.delivery_latency.threshold_seconds' => 120]);

    expect((new DeliveryLatencyCheck)->evaluate(messageSentSecondsAgo($secondsAgo))->passed)->toBe($passes);
})->with([
    'on time' => [1.5, true],
    'exactly at the threshold' => [120, true],
    'just over' => [120.5, false],
    'device clock ahead' => [-60, true],
]);

test('clock skew fails only when the device clock is ahead by more than the tolerance', function (float $secondsAgo, bool $passes) {
    config(['checks.clock_skew.tolerance_seconds' => 30]);

    expect((new ClockSkewCheck)->evaluate(messageSentSecondsAgo($secondsAgo))->passed)->toBe($passes);
})->with([
    'normal delay' => [5, true],
    'ahead, within tolerance' => [-30, true],
    'ahead, just over' => [-30.5, false],
    'very late (that is latency, not skew)' => [600, true],
]);

test('a failure records the measured value and the threshold', function () {
    config(['checks.delivery_latency.threshold_seconds' => 120]);

    $result = (new DeliveryLatencyCheck)->evaluate(messageSentSecondsAgo(184.25));

    expect($result->measuredValue)->toBe(184.25)
        ->and($result->threshold)->toBe(120.0);
});
