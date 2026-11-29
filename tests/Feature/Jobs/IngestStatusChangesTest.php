<?php

use App\Actions\MqttIngest\RecordLastSeen;
use App\Enums\DeviceStatusEnum;
use App\Enums\MessageTypeEnum;
use App\Jobs\IngestMessages;
use App\Models\Device;
use App\Mqtt\MessageParser\IncomingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;

beforeEach(function () {
    $this->freezeTime();
    $this->device = Device::factory()->create([
        'status' => DeviceStatusEnum::Offline,
        'status_session' => null,
        'status_changed_at' => null,
    ]);
});

function statusMessage(int $deviceId, DeviceStatusEnum $status, string $session, CarbonImmutable $occurredAt): IncomingMessage
{
    return new IncomingMessage(
        type: MessageTypeEnum::Status,
        deviceId: $deviceId,
        deviceIdentifier: 'ws-00042',
        occurredAt: $occurredAt,
        receivedAt: CarbonImmutable::now(),
        values: ['status' => $status->value, 'status_session' => $session],
    );
}

/**
 * @param  list<IncomingMessage>  $messages
 */
function ingestStatus(array $messages): void
{
    (new IngestMessages(MessageTypeEnum::Status, $messages))->handle();
}

test('an online message sets the device online with its new session', function () {
    $connectedAt = CarbonImmutable::now()->subSeconds(2);

    ingestStatus([statusMessage($this->device->id, DeviceStatusEnum::Online, 'session-2', $connectedAt)]);

    expect($this->device->fresh())
        ->status->toBe(DeviceStatusEnum::Online)
        ->status_session->toBe('session-2')
        ->status_changed_at->getTimestamp()->toBe($connectedAt->getTimestamp());
});

test('a last will for the current session sets the device offline', function () {
    $now = CarbonImmutable::now();

    ingestStatus([
        statusMessage($this->device->id, DeviceStatusEnum::Online, 'session-2', $now->subMinutes(10)),
        statusMessage($this->device->id, DeviceStatusEnum::Offline, 'session-2', $now),
    ]);

    expect($this->device->fresh())
        ->status->toBe(DeviceStatusEnum::Offline)
        ->status_changed_at->getTimestamp()->toBe($now->getTimestamp());
});

test("the old connection's last will arriving after a reconnect is ignored", function () {
    $now = CarbonImmutable::now();

    ingestStatus([statusMessage($this->device->id, DeviceStatusEnum::Online, 'session-2', $now->subSeconds(5))]);
    ingestStatus([statusMessage($this->device->id, DeviceStatusEnum::Offline, 'session-1', $now)]);

    expect($this->device->fresh())
        ->status->toBe(DeviceStatusEnum::Online)
        ->status_session->toBe('session-2');
});

test('an older online arriving late does not replace a newer status', function () {
    $now = CarbonImmutable::now();

    ingestStatus([statusMessage($this->device->id, DeviceStatusEnum::Online, 'session-2', $now)]);
    ingestStatus([statusMessage($this->device->id, DeviceStatusEnum::Online, 'session-1', $now->subHour())]);

    expect($this->device->fresh()->status_session)->toBe('session-2');
});

test('status messages do not record the device as last seen', function () {
    Redis::shouldReceive('zadd')->never();

    ingestStatus([statusMessage($this->device->id, DeviceStatusEnum::Online, 'session-2', CarbonImmutable::now())]);

    expect(config('ingest.steps.status'))->not->toContain(RecordLastSeen::class);
});
