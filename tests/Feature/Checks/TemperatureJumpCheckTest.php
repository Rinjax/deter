<?php

use App\Checks\CheckContext;
use App\Checks\CheckResult;
use App\Checks\TemperatureJumpCheck;
use App\Enums\MessageTypeEnum;
use App\Models\Device;
use App\Models\Reading;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config(['checks.temperature_jump.threshold_celsius' => 10]);
    $this->device = Device::factory()->create();
    $this->now = CarbonImmutable::parse('2026-11-28 12:00:00');
});

/**
 * Stores the device's previous reading a minute ago at $previous °C, then checks a
 * reading now at $temperature °C.
 */
function checkTemperatureAfter(Device $device, CarbonImmutable $now, ?float $previous, ?float $temperature): ?CheckResult
{
    Reading::factory()->for($device)->create([
        'recorded_at' => $now->subMinute(),
        'temperature_celsius' => $previous,
    ]);

    return (new TemperatureJumpCheck)->evaluate(CheckContext::for(new IncomingMessage(
        type: MessageTypeEnum::Readings,
        deviceId: $device->id,
        deviceIdentifier: $device->device_id,
        occurredAt: $now,
        receivedAt: $now,
        values: ['temperature_celsius' => $temperature],
    )));
}

test('a sudden temperature jump fails', function () {
    $result = checkTemperatureAfter($this->device, $this->now, previous: 18.0, temperature: 29.0);

    expect($result)
        ->passed->toBeFalse()
        ->measuredValue->toBe(11.0)
        ->threshold->toBe(10.0);
});

test('fails only when the change is over the threshold, up or down', function (float $previous, float $temperature, bool $passes) {
    expect(checkTemperatureAfter($this->device, $this->now, $previous, $temperature)->passed)->toBe($passes);
})->with([
    'steady' => [18.0, 18.4, true],
    'exactly the threshold' => [18.0, 28.0, true],
    'just over the threshold' => [18.0, 28.1, false],
    'sudden drop' => [29.0, 18.0, false],
]);

test('skips when there is nothing to compare', function (?float $previous, ?float $temperature) {
    expect(checkTemperatureAfter($this->device, $this->now, $previous, $temperature))->toBeNull();
})->with([
    'no temperature now' => [18.0, null],
    'no temperature before' => [null, 29.0],
]);

test('skips the first reading from a device', function () {
    $context = CheckContext::for(new IncomingMessage(
        type: MessageTypeEnum::Readings,
        deviceId: $this->device->id,
        deviceIdentifier: $this->device->device_id,
        occurredAt: $this->now,
        receivedAt: $this->now,
        values: ['temperature_celsius' => 29.0],
    ));

    expect((new TemperatureJumpCheck)->evaluate($context))->toBeNull();
});
