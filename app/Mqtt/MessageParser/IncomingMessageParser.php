<?php

namespace App\Mqtt\MessageParser;

use App\Enums\DeviceStatusEnum;
use App\Enums\ErrorSeverityEnum;
use App\Enums\MessageTypeEnum;
use App\Enums\RejectionReasonEnum;
use App\Models\DeviceError;
use App\Models\DeviceHealthReport;
use App\Models\Reading;
use App\Mqtt\KnownDevices\KnownDevicesInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Turns a raw MQTT message into an IncomingMessage, or says why it was rejected.
 *
 * - the device ID comes from the topic only, never the payload;
 * - the device must be provisioned (KnownDevices);
 * - payload keys are abbreviated (temp_c) and are translated to column names (temperature_celsius);
 * - `ts` is Unix seconds; too old for its retention window, or more than 5 minutes
 *   ahead, is rejected.
 */
class IncomingMessageParser implements IncomingMessageParserInterface
{
    /**
     * A full reading is ~90 bytes, so anything near this is not a real device message.
     */
    public const MAX_PAYLOAD_BYTES = 1024;

    /**
     * A device `ts` further ahead than this is rejected: storing it would put the reading in the wrong place.
     */
    public const MAX_FUTURE_SECONDS = 300;

    /**
     * weather/v1/devices/{device_id}/{type}.
     */
    private const TOPIC_PATTERN = '#^weather/v1/devices/([a-z0-9][a-z0-9-]{2,31})/([a-z]+)$#';

    /**
     * Payload key => database column, per message type. `ts` isn't listed: it becomes `occurredAt`.
     */
    private const COLUMNS = [
        'readings' => [
            'temp_c' => 'temperature_celsius',
            'hum_pct' => 'humidity_percent',
            'wind_ms' => 'wind_speed_ms',
            'gust_ms' => 'wind_gust_ms',
            'wind_deg' => 'wind_direction_deg',
        ],
        'status' => [
            'state' => 'status',
            'sid' => 'status_session',
        ],
        'health' => [
            'batt_pct' => 'battery_percent',
            'rssi_dbm' => 'rssi_dbm',
            'fw' => 'firmware',
            'up_s' => 'uptime_seconds',
        ],
        'errors' => [
            'sev' => 'severity',
            'code' => 'code',
            'sensor' => 'sensor',
            'msg' => 'message',
        ],
    ];

    public function __construct(private readonly KnownDevicesInterface $knownDevices) {}

    public function parse(string $topic, string $payload, CarbonImmutable $receivedAt): IncomingMessage|RejectedMessage
    {
        if (preg_match(self::TOPIC_PATTERN, $topic, $topicParts) !== 1) {
            return new RejectedMessage(RejectionReasonEnum::InvalidTopic, "topic: {$topic}");
        }

        [, $deviceIdentifier, $typeName] = $topicParts;
        $type = MessageTypeEnum::tryFrom($typeName);

        if ($type === null) {
            return new RejectedMessage(
                RejectionReasonEnum::InvalidTopic,
                "unknown message type: {$typeName}"
            );
        }

        $deviceId = $this->knownDevices->idFor($deviceIdentifier);

        if ($deviceId === null) {
            return new RejectedMessage(RejectionReasonEnum::UnknownDevice, "device: {$deviceIdentifier}");
        }

        if (strlen($payload) > self::MAX_PAYLOAD_BYTES) {
            return new RejectedMessage(RejectionReasonEnum::PayloadTooLarge, strlen($payload).' bytes');
        }

        $data = json_decode($payload, associative: true);

        // json_decode gives [] for both {} and []; a non-empty list means a JSON array, not an object.
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            return new RejectedMessage(RejectionReasonEnum::InvalidJson, 'payload must be a JSON object');
        }

        // The same thing Laravel's ConvertEmptyStringsToNull middleware does for web requests:
        // "" means "no value", so it is treated like a missing field.
        $data = array_map(fn ($value) => $value === '' ? null : $value, $data);

        $keys = array_keys($this->rules($type));

        // Error messages use the payload key itself ("The temp_c field ..."), not "temp c".
        $validator = Validator::make($data, $this->rules($type), attributes: array_combine($keys, $keys));

        if ($validator->fails()) {
            $firstKey = $validator->errors()->keys()[0];

            return new RejectedMessage(
                RejectionReasonEnum::InvalidField,
                "{$firstKey}: {$validator->errors()->first($firstKey)}"
            );
        }

        /** @var array<string, int|float|string|null> $validated */
        $validated = $validator->validated();

        // A last will (`offline`) is fixed at connect time and so has no ts: the received time is used.
        $occurredAt = $type === MessageTypeEnum::Status && $validated['state'] === DeviceStatusEnum::Offline->value
            ? $receivedAt
            : CarbonImmutable::createFromTimestamp((int) $validated['ts'], 'UTC');

        $retentionDays = $this->retentionDays($type);

        if ($retentionDays !== null && $occurredAt->lt($receivedAt->subDays($retentionDays))) {
            return new RejectedMessage(
                RejectionReasonEnum::TooOld,
                "ts is older than {$retentionDays} days"
            );
        }

        if ($occurredAt->getTimestamp() - $receivedAt->getTimestamp() > self::MAX_FUTURE_SECONDS) {
            return new RejectedMessage(
                RejectionReasonEnum::TooFarInFuture,
                "ts is {$occurredAt->toIso8601ZuluString()}"
            );
        }

        return new IncomingMessage(
            type: $type,
            deviceId: $deviceId,
            deviceIdentifier: $deviceIdentifier,
            occurredAt: $occurredAt,
            receivedAt: $receivedAt,
            values: $this->mapToDatabaseColumns($type, $validated),
        );
    }

    /**
     * Validation rules per message type, keyed by payload key.
     *
     * @return array<string, array<int, mixed>|string>
     */
    private function rules(MessageTypeEnum $type): array
    {
        $timestamp = 'required|integer:strict|min:1';

        return match ($type) {
            MessageTypeEnum::Readings => [
                'ts' => $timestamp,
                // required_without_all on one sensor = "at least one sensor value must be sent".
                'temp_c' => 'nullable|required_without_all:hum_pct,wind_ms,gust_ms,wind_deg|numeric:strict|between:-90,60',
                'hum_pct' => 'nullable|numeric:strict|between:0,100',
                'wind_ms' => 'nullable|numeric:strict|between:0,120',
                'gust_ms' => 'nullable|numeric:strict|between:0,120',
                'wind_deg' => 'nullable|integer:strict|between:0,359',
            ],
            MessageTypeEnum::Status => [
                'state' => ['required', Rule::enum(DeviceStatusEnum::class)],
                'sid' => 'required|string|max:64',
                'ts' => 'required_if:state,online|integer:strict|min:1',
            ],
            MessageTypeEnum::Health => [
                'ts' => $timestamp,
                'batt_pct' => 'nullable|integer:strict|between:0,100',
                'rssi_dbm' => 'nullable|integer:strict|between:-150,0',
                'fw' => 'nullable|string|max:32',
                'up_s' => 'nullable|integer:strict|between:0,4294967295',
            ],
            MessageTypeEnum::Errors => [
                'ts' => $timestamp,
                'sev' => ['required', Rule::enum(ErrorSeverityEnum::class)],
                'code' => 'required|string|max:64|regex:/^[A-Z0-9_]+$/',
                'sensor' => 'nullable|string|max:32',
                'msg' => 'nullable|string|max:255',
            ],
        };
    }

    /**
     * Translate validated payload keys to column names. A field the device didn't send becomes null.
     *
     * @param  array<string, int|float|string|null>  $validated
     * @return array<string, int|float|string|null>
     */
    private function mapToDatabaseColumns(MessageTypeEnum $type, array $validated): array
    {
        $values = [];

        foreach (self::COLUMNS[$type->value] as $key => $column) {
            $values[$column] = $validated[$key] ?? null;
        }

        return $values;
    }

    /**
     * Days a device timestamp may lag behind, matching each table's retention.
     * Status has no limit: it describes the connection now, whatever its `ts`.
     */
    private function retentionDays(MessageTypeEnum $type): ?int
    {
        return match ($type) {
            MessageTypeEnum::Readings => Reading::RETENTION_DAYS,
            MessageTypeEnum::Health => DeviceHealthReport::RETENTION_DAYS,
            MessageTypeEnum::Errors => DeviceError::RETENTION_DAYS,
            MessageTypeEnum::Status => null,
        };
    }
}
