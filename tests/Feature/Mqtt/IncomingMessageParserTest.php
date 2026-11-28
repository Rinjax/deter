<?php

use App\Enums\MessageTypeEnum;
use App\Enums\RejectionReasonEnum;
use App\Models\Device;
use App\Mqtt\KnownDevices\KnownDevicesInterface;
use App\Mqtt\MessageParser\IncomingMessage;
use App\Mqtt\MessageParser\IncomingMessageParser;
use App\Mqtt\MessageParser\RejectedMessage;
use Carbon\CarbonImmutable;

/** 2026-11-27 12:00:00 UTC */
const PARSER_TEST_NOW = 1795780800;

beforeEach(function () {
    $this->device = Device::factory()->create(['device_id' => 'ws-00042']);
    app(KnownDevicesInterface::class)->refresh();

    $this->receivedAt = CarbonImmutable::createFromTimestamp(PARSER_TEST_NOW, 'UTC')->addMilliseconds(250);
    $this->parse = fn (string $topic, array|string $payload) => app(IncomingMessageParser::class)->parse(
        $topic,
        is_array($payload) ? json_encode($payload) : $payload,
        $this->receivedAt,
    );
});

test('accepts a reading and translates the payload keys to column names', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/readings', [
        'ts' => PARSER_TEST_NOW - 2, 'temp_c' => 21.4, 'hum_pct' => 58.5, 'wind_ms' => 3.1, 'gust_ms' => 5.4, 'wind_deg' => 270,
    ]);

    expect($result)->toBeInstanceOf(IncomingMessage::class)
        ->and($result->type)->toBe(MessageTypeEnum::Readings)
        ->and($result->deviceId)->toBe($this->device->id)
        ->and($result->deviceIdentifier)->toBe('ws-00042')
        ->and($result->occurredAt->getTimestamp())->toBe(PARSER_TEST_NOW - 2)
        ->and($result->receivedAt)->toBe($this->receivedAt)
        ->and($result->shouldStore)->toBeTrue()
        ->and($result->values)->toBe([
            'temperature_celsius' => 21.4,
            'humidity_percent' => 58.5,
            'wind_speed_ms' => 3.1,
            'wind_gust_ms' => 5.4,
            'wind_direction_deg' => 270,
        ]);
});

test('accepts a reading with only some sensors', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/readings', ['ts' => PARSER_TEST_NOW, 'temp_c' => -3.5]);

    expect($result->values)->toMatchArray(['temperature_celsius' => -3.5, 'wind_speed_ms' => null]);
});

test('accepts health, translating its keys', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/health', [
        'ts' => PARSER_TEST_NOW, 'batt_pct' => 87, 'rssi_dbm' => -67, 'fw' => '1.4.2', 'up_s' => 86400,
    ]);

    expect($result->values)->toBe([
        'battery_percent' => 87, 'rssi_dbm' => -67, 'firmware' => '1.4.2', 'uptime_seconds' => 86400,
    ]);
});

test('accepts an error, translating its keys', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/errors', [
        'ts' => PARSER_TEST_NOW, 'sev' => 'error', 'code' => 'SENSOR_UNRESPONSIVE', 'sensor' => 'wind', 'msg' => 'Anemometer not responding',
    ]);

    expect($result->values)->toBe([
        'severity' => 'error', 'code' => 'SENSOR_UNRESPONSIVE', 'sensor' => 'wind', 'message' => 'Anemometer not responding',
    ]);
});

test('accepts an online status with its ts', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/status', ['state' => 'online', 'sid' => '1795780800', 'ts' => PARSER_TEST_NOW - 1]);

    expect($result->values)->toBe(['status' => 'online', 'status_session' => '1795780800'])
        ->and($result->occurredAt->getTimestamp())->toBe(PARSER_TEST_NOW - 1);
});

test('uses the received time for an offline status, because a last will has no ts', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/status', ['state' => 'offline', 'sid' => '1795780800']);

    expect($result->values)->toBe(['status' => 'offline', 'status_session' => '1795780800'])
        ->and($result->occurredAt)->toBe($this->receivedAt);
});

test('rejects bad topics', function (string $topic) {
    $result = ($this->parse)($topic, ['ts' => PARSER_TEST_NOW, 'temp_c' => 20]);

    expect($result)->toBeInstanceOf(RejectedMessage::class)
        ->and($result->reason)->toBe(RejectionReasonEnum::InvalidTopic);
})->with([
    'wrong prefix' => 'weather/v2/devices/ws-00042/readings',
    'unknown type' => 'weather/v1/devices/ws-00042/commands',
    'upper-case device ID' => 'weather/v1/devices/WS-00042/readings',
    'extra level' => 'weather/v1/devices/ws-00042/readings/extra',
]);

test('rejects a device that is not provisioned', function () {
    $result = ($this->parse)('weather/v1/devices/ws-99999/readings', ['ts' => PARSER_TEST_NOW, 'temp_c' => 20]);

    expect($result->reason)->toBe(RejectionReasonEnum::UnknownDevice);
});

test('rejects a payload over the size limit', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/readings', str_repeat('x', IncomingMessageParser::MAX_PAYLOAD_BYTES + 1));

    expect($result->reason)->toBe(RejectionReasonEnum::PayloadTooLarge);
});

test('rejects payloads that are not a JSON object', function (string $payload) {
    expect(($this->parse)('weather/v1/devices/ws-00042/readings', $payload)->reason)->toBe(RejectionReasonEnum::InvalidJson);
})->with([
    'not JSON' => '{ts:1795780800}',
    'a JSON array' => '[1795780800, 21.4]',
    'a JSON number' => '21.4',
]);

test('rejects invalid fields', function (string $type, array $payload, string $detail) {
    $result = ($this->parse)("weather/v1/devices/ws-00042/{$type}", $payload);

    expect($result->reason)->toBe(RejectionReasonEnum::InvalidField)
        ->and($result->detail)->toBe($detail);
})->with([
    'missing ts' => ['readings', ['temp_c' => 20], 'ts: The ts field is required.'],
    'ts as an ISO string' => ['readings', ['ts' => '2026-11-27T12:00:00Z', 'temp_c' => 20], 'ts: The ts field must be an integer.'],
    'ts in milliseconds as a float' => ['readings', ['ts' => 1795780800.5, 'temp_c' => 20], 'ts: The ts field must be an integer.'],
    'no sensor values' => ['readings', ['ts' => PARSER_TEST_NOW], 'temp_c: The temp_c field is required when none of hum_pct / wind_ms / gust_ms / wind_deg are present.'],
    'temperature too high' => ['readings', ['ts' => PARSER_TEST_NOW, 'temp_c' => 61], 'temp_c: The temp_c field must be between -90 and 60.'],
    'humidity as a string' => ['readings', ['ts' => PARSER_TEST_NOW, 'hum_pct' => '58'], 'hum_pct: The hum_pct field must be a number.'],
    'wind direction 360' => ['readings', ['ts' => PARSER_TEST_NOW, 'wind_deg' => 360], 'wind_deg: The wind_deg field must be between 0 and 359.'],
    'wind direction with decimals' => ['readings', ['ts' => PARSER_TEST_NOW, 'wind_deg' => 90.5], 'wind_deg: The wind_deg field must be an integer.'],
    'battery over 100' => ['health', ['ts' => PARSER_TEST_NOW, 'batt_pct' => 101], 'batt_pct: The batt_pct field must be between 0 and 100.'],
    'firmware too long' => ['health', ['ts' => PARSER_TEST_NOW, 'fw' => str_repeat('1', 33)], 'fw: The fw field must not be greater than 32 characters.'],
    'unknown severity' => ['errors', ['ts' => PARSER_TEST_NOW, 'sev' => 'fatal', 'code' => 'X'], 'sev: The selected sev is invalid.'],
    'lower-case code' => ['errors', ['ts' => PARSER_TEST_NOW, 'sev' => 'error', 'code' => 'sensor_down'], 'code: The code field format is invalid.'],
    'missing code' => ['errors', ['ts' => PARSER_TEST_NOW, 'sev' => 'error'], 'code: The code field is required.'],
    'unknown state' => ['status', ['state' => 'sleeping', 'sid' => '1'], 'state: The selected state is invalid.'],
    'missing session' => ['status', ['state' => 'offline'], 'sid: The sid field is required.'],
    'online without ts' => ['status', ['state' => 'online', 'sid' => '1'], 'ts: The ts field is required when state is online.'],
]);

test('rejects a ts older than its retention window', function (string $type, array $payload, int $days) {
    $result = ($this->parse)("weather/v1/devices/ws-00042/{$type}", ['ts' => PARSER_TEST_NOW - $days * 86400 - 1, ...$payload]);

    expect($result->reason)->toBe(RejectionReasonEnum::TooOld);
})->with([
    'reading over 7 days' => ['readings', ['temp_c' => 20], 7],
    'health over 30 days' => ['health', ['batt_pct' => 50], 30],
    'error over 30 days' => ['errors', ['sev' => 'error', 'code' => 'X'], 30],
]);

test('accepts a ts exactly at the retention limit', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/readings', ['ts' => PARSER_TEST_NOW - 7 * 86400 + 1, 'temp_c' => 20]);

    expect($result)->toBeInstanceOf(IncomingMessage::class);
});

test('keeps a ts more than 5 minutes ahead for the clock-skew check, but not for storing', function () {
    $justInside = ($this->parse)('weather/v1/devices/ws-00042/readings', ['ts' => PARSER_TEST_NOW + 300, 'temp_c' => 20]);
    $tooFar = ($this->parse)('weather/v1/devices/ws-00042/readings', ['ts' => PARSER_TEST_NOW + 301, 'temp_c' => 20]);

    expect($justInside->shouldStore)->toBeTrue()
        ->and($tooFar)->toBeInstanceOf(IncomingMessage::class)
        ->and($tooFar->shouldStore)->toBeFalse();
});

test('treats an empty string as no value', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/health', ['ts' => PARSER_TEST_NOW, 'fw' => '']);

    expect($result->values['firmware'])->toBeNull();
});

test('ignores payload keys it does not know', function () {
    $result = ($this->parse)('weather/v1/devices/ws-00042/readings', ['ts' => PARSER_TEST_NOW, 'temp_c' => 20, 'pressure_hpa' => 1013.2]);

    expect($result->values)->not->toHaveKey('pressure_hpa');
});
