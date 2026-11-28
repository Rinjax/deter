<?php

use App\Checks\CheckContext;
use App\Checks\CheckOutcome;
use App\Checks\DeliveryLatencyCheck;
use App\Checks\LowBatteryCheck;
use App\Checks\OldFirmwareCheck;
use App\Checks\RunMessageChecks;
use App\Checks\WeakSignalCheck;
use App\Enums\ErrorSeverityEnum;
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

    expect((new DeliveryLatencyCheck)->evaluate(CheckContext::for(messageSentSecondsAgo($secondsAgo)))->passed)->toBe($passes);
})->with([
    'on time' => [1.5, true],
    'exactly at the threshold' => [120, true],
    'just over' => [120.5, false],
    'device clock ahead' => [-60, true],
]);

test('a failure records the measured value and the threshold', function () {
    config(['checks.delivery_latency.threshold_seconds' => 120]);

    $result = (new DeliveryLatencyCheck)->evaluate(CheckContext::for(messageSentSecondsAgo(184.25)));

    expect($result->measuredValue)->toBe(184.25)
        ->and($result->threshold)->toBe(120.0);
});

function healthMessage(array $values): IncomingMessage
{
    $receivedAt = CarbonImmutable::parse('2026-11-28 12:00:00');

    return new IncomingMessage(
        type: MessageTypeEnum::Health,
        deviceId: 1,
        deviceIdentifier: 'ws-00001',
        occurredAt: $receivedAt,
        receivedAt: $receivedAt,
        values: ['battery_percent' => null, 'rssi_dbm' => null, 'firmware' => null, 'uptime_seconds' => null, ...$values],
    );
}

test('low battery fails only below its threshold', function (int $battery, bool $passes) {
    config(['checks.low_battery.threshold_percent' => 20]);

    expect((new LowBatteryCheck)->evaluate(CheckContext::for(healthMessage(['battery_percent' => $battery])))->passed)->toBe($passes);
})->with([
    'full' => [100, true],
    'exactly at the threshold' => [20, true],
    'just under' => [19, false],
    'empty' => [0, false],
]);

test('weak signal fails only below its threshold', function (int $rssi, bool $passes) {
    config(['checks.weak_signal.threshold_dbm' => -100]);

    expect((new WeakSignalCheck)->evaluate(CheckContext::for(healthMessage(['rssi_dbm' => $rssi])))->passed)->toBe($passes);
})->with([
    'strong' => [-55, true],
    'exactly at the threshold' => [-100, true],
    'just under' => [-101, false],
    'very weak' => [-130, false],
]);

test('battery and signal failures record the value and threshold', function () {
    config(['checks.low_battery.threshold_percent' => 20, 'checks.weak_signal.threshold_dbm' => -100]);
    $message = healthMessage(['battery_percent' => 7, 'rssi_dbm' => -112]);

    expect((new LowBatteryCheck)->evaluate(CheckContext::for($message)))
        ->measuredValue->toBe(7.0)
        ->threshold->toBe(20.0)
        ->and((new WeakSignalCheck)->evaluate(CheckContext::for($message)))
        ->measuredValue->toBe(-112.0)
        ->threshold->toBe(-100.0);
});

test('battery and signal checks skip a report without those values', function () {
    $message = healthMessage([]);

    expect((new LowBatteryCheck)->evaluate(CheckContext::for($message)))->toBeNull()
        ->and((new WeakSignalCheck)->evaluate(CheckContext::for($message)))->toBeNull();
});

test('old firmware fails only below the minimum version', function (string $firmware, bool $passes) {
    config(['checks.old_firmware.minimum_version' => '1.4.0']);

    expect((new OldFirmwareCheck)->evaluate(CheckContext::for(healthMessage(['firmware' => $firmware])))->passed)->toBe($passes);
})->with([
    'newer' => ['1.4.2', true],
    'exactly the minimum' => ['1.4.0', true],
    'older' => ['1.3.9', false],
    // A text comparison would call this older than 1.4.0.
    'two-digit minor version' => ['1.10.0', true],
]);

test('an old firmware failure records no value or threshold', function () {
    config(['checks.old_firmware.minimum_version' => '1.4.0']);

    expect((new OldFirmwareCheck)->evaluate(CheckContext::for(healthMessage(['firmware' => '1.3.0']))))
        ->measuredValue->toBeNull()
        ->threshold->toBeNull();
});

test('the firmware check skips a report without firmware', function () {
    expect((new OldFirmwareCheck)->evaluate(CheckContext::for(healthMessage([]))))->toBeNull();
});

test('each message type runs its own list of checks', function () {
    $reading = messageSentSecondsAgo(1);
    $health = healthMessage(['battery_percent' => 50, 'rssi_dbm' => -70, 'firmware' => '1.4.2']);

    $checkNames = fn (array $outcomes) => array_map(fn (CheckOutcome $outcome) => $outcome->checkName, $outcomes);

    expect($checkNames((new RunMessageChecks)->handle([$reading])))->toBe(['delivery_latency'])
        ->and($checkNames((new RunMessageChecks)->handle([$health])))->toBe(['delivery_latency', 'low_battery', 'weak_signal', 'old_firmware']);
});

test('only the checks enabled in config run', function () {
    config(['checks.enabled' => [LowBatteryCheck::class]]);

    $outcomes = (new RunMessageChecks)->handle([healthMessage(['battery_percent' => 50, 'rssi_dbm' => -70])]);

    expect(array_map(fn (CheckOutcome $outcome) => $outcome->checkName, $outcomes))->toBe(['low_battery']);
});

test('an outcome takes its severity from the check config', function () {
    config(['checks.low_battery.severity' => 'critical']);

    $outcomes = (new RunMessageChecks)->handle([healthMessage(['battery_percent' => 5])]);

    expect(collect($outcomes)->firstWhere('checkName', 'low_battery')->severity)->toBe(ErrorSeverityEnum::Critical);
});

test('a skipped check gives no outcome', function () {
    $outcomes = (new RunMessageChecks)->handle([healthMessage(['rssi_dbm' => -70])]);

    expect(array_map(fn (CheckOutcome $outcome) => $outcome->checkName, $outcomes))->toBe(['delivery_latency', 'weak_signal']);
});
