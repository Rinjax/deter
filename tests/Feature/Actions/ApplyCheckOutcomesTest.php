<?php

use App\Actions\MqttIngest\ApplyCheckOutcomes;
use App\Checks\CheckOutcome;
use App\Checks\CheckResult;
use App\Enums\AlertStatusEnum;
use App\Enums\ErrorSeverityEnum;
use App\Events\AlertOpenedEvent;
use App\Events\AlertResolvedEvent;
use App\Models\Alert;
use App\Models\Device;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    config(['checks.delivery_latency.resolve_after_passes' => 3]);
    $this->device = Device::factory()->create();
    $this->start = CarbonImmutable::parse('2026-11-28 12:00:00');
});

/**
 * A delivery-latency outcome $seconds after the test's start time, to the millisecond.
 */
function latencyOutcome(int $deviceId, CarbonImmutable $start, float $seconds, bool $passed): CheckOutcome
{
    return new CheckOutcome(
        checkName: 'delivery_latency',
        severity: ErrorSeverityEnum::Warning,
        deviceId: $deviceId,
        result: $passed ? CheckResult::pass() : CheckResult::fail(184, 120),
        evaluatedAt: $start->addMilliseconds((int) round($seconds * 1000)),
    );
}

test('passing with no open alert writes nothing', function () {
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0, passed: true)]);

    expect(Alert::query()->count())->toBe(0);
});

test('a failure opens an alert', function () {
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0, passed: false)]);

    expect(Alert::query()->sole())
        ->status->toBe(AlertStatusEnum::Open)
        ->open_key->toBe("{$this->device->id}:delivery_latency")
        ->opened_at->getTimestamp()->toBe($this->start->getTimestamp())
        ->failure_count->toBe(1)
        ->measured_value->toBe(184.0)
        ->threshold->toBe(120.0);
});

test('further failures update the same alert', function () {
    (new ApplyCheckOutcomes)->handle([
        latencyOutcome($this->device->id, $this->start, 0, passed: false),
        latencyOutcome($this->device->id, $this->start, 60, passed: false),
    ]);

    expect(Alert::query()->sole())
        ->failure_count->toBe(2)
        ->last_failed_at->getTimestamp()->toBe($this->start->addSeconds(60)->getTimestamp());
});

test('resolves after enough passes in a row, and a failure in between resets the count', function () {
    $engine = new ApplyCheckOutcomes;
    $engine->handle([
        latencyOutcome($this->device->id, $this->start, 0, passed: false),
        latencyOutcome($this->device->id, $this->start, 60, passed: true),
        latencyOutcome($this->device->id, $this->start, 120, passed: true),
        latencyOutcome($this->device->id, $this->start, 180, passed: false),
        latencyOutcome($this->device->id, $this->start, 240, passed: true),
        latencyOutcome($this->device->id, $this->start, 300, passed: true),
    ]);

    expect(Alert::query()->sole())->status->toBe(AlertStatusEnum::Open)->consecutive_passes->toBe(2);

    $engine->handle([latencyOutcome($this->device->id, $this->start, 360, passed: true)]);

    expect(Alert::query()->sole())
        ->status->toBe(AlertStatusEnum::Resolved)
        ->open_key->toBeNull()
        ->resolved_at->getTimestamp()->toBe($this->start->addSeconds(360)->getTimestamp());
});

test('a failure after resolving opens a new alert', function () {
    Alert::factory()->resolved()->create([
        'device_id' => $this->device->id,
        'check_name' => 'delivery_latency',
        'opened_at' => $this->start->subHour(),
        'last_evaluated_at' => $this->start->subMinutes(30),
    ]);

    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0, passed: false)]);

    expect(Alert::query()->where('status', AlertStatusEnum::Open)->count())->toBe(1)
        ->and(Alert::query()->count())->toBe(2);
});

test('applying the same outcomes twice changes nothing the second time', function () {
    $outcomes = [
        latencyOutcome($this->device->id, $this->start, 0, passed: false),
        latencyOutcome($this->device->id, $this->start, 60, passed: true),
    ];

    (new ApplyCheckOutcomes)->handle($outcomes);
    (new ApplyCheckOutcomes)->handle($outcomes);

    expect(Alert::query()->sole())->failure_count->toBe(1)->consecutive_passes->toBe(1);
});

test('an older outcome arriving late is ignored', function () {
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 60, passed: false)]);
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 30, passed: true)]);

    expect(Alert::query()->sole())->consecutive_passes->toBe(0);
});

test('an older failure arriving after the alert resolved does not reopen it', function () {
    config(['checks.delivery_latency.resolve_after_passes' => 1]);

    (new ApplyCheckOutcomes)->handle([
        latencyOutcome($this->device->id, $this->start, 0, passed: false),
        latencyOutcome($this->device->id, $this->start, 60, passed: true),
    ]);
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 30, passed: false)]);

    expect(Alert::query()->sole()->status)->toBe(AlertStatusEnum::Resolved);
});

test('two outcomes received in the same second both count', function () {
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0.1, passed: false)]);
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0.6, passed: false)]);

    expect(Alert::query()->sole())
        ->failure_count->toBe(2)
        ->last_evaluated_at->format('H:i:s.v')->toBe('12:00:00.600');
});

test('alert events are dispatched only once the batch commits', function () {
    $dispatched = 0;
    Event::listen(AlertOpenedEvent::class, function () use (&$dispatched) {
        $dispatched++;
    });

    DB::transaction(function () use (&$dispatched) {
        (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0, passed: false)]);

        expect($dispatched)->toBe(0);
    });

    expect($dispatched)->toBe(1);
});

test('a batch that fails part way rolls back and announces nothing', function () {
    $dispatched = 0;
    Event::listen(AlertOpenedEvent::class, function () use (&$dispatched) {
        $dispatched++;
    });

    // The second outcome is for a device that doesn't exist, so its insert fails.
    expect(fn () => (new ApplyCheckOutcomes)->handle([
        latencyOutcome($this->device->id, $this->start, 0, passed: false),
        latencyOutcome($this->device->id + 1000, $this->start, 0, passed: false),
    ]))->toThrow(QueryException::class);

    expect(Alert::query()->count())->toBe(0)
        ->and($dispatched)->toBe(0);
});

test('alerts are kept separate per device and per check', function () {
    $other = Device::factory()->create();

    (new ApplyCheckOutcomes)->handle([
        latencyOutcome($this->device->id, $this->start, 0, passed: false),
        latencyOutcome($other->id, $this->start, 0, passed: false),
        new CheckOutcome('other_check', ErrorSeverityEnum::Warning, $this->device->id, CheckResult::fail(45, 30), $this->start),
    ]);

    expect(Alert::query()->pluck('open_key')->sort()->values()->all())->toBe(collect([
        "{$this->device->id}:delivery_latency",
        "{$other->id}:delivery_latency",
        "{$this->device->id}:other_check",
    ])->sort()->values()->all());
});

test('opening and resolving an alert broadcast events, repeat failures do not', function () {
    Event::fake([AlertOpenedEvent::class, AlertResolvedEvent::class]);
    config(['checks.delivery_latency.resolve_after_passes' => 1]);

    (new ApplyCheckOutcomes)->handle([
        latencyOutcome($this->device->id, $this->start, 0, passed: false),
        latencyOutcome($this->device->id, $this->start, 60, passed: false),
        latencyOutcome($this->device->id, $this->start, 120, passed: true),
    ]);

    Event::assertDispatchedTimes(AlertOpenedEvent::class, 1);
    Event::assertDispatchedTimes(AlertResolvedEvent::class, 1);
});

test('alert events broadcast on the alerts channel with the alert and its device', function () {
    $alert = Alert::factory()->create([
        'device_id' => $this->device->id,
        'check_name' => 'low_battery',
        'measured_value' => 7,
        'threshold' => 20,
    ]);

    $event = new AlertOpenedEvent($alert);

    expect($event)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($event->broadcastOn()->name)->toBe('alerts')
        ->and($event->broadcastAs())->toBe('alert.opened')
        ->and((new AlertResolvedEvent($alert))->broadcastAs())->toBe('alert.resolved')
        ->and($event->broadcastWith())->toMatchArray([
            'id' => $alert->id,
            'check_name' => 'low_battery',
            'device' => ['device_id' => $this->device->device_id, 'name' => $this->device->name],
            'measured_value' => 7.0,
            'threshold' => 20.0,
            'resolved_at' => null,
        ]);
});

test('each check resolves after its own number of passes, or the default when it sets none', function () {
    config(['checks.resolve_after_passes' => 2, 'checks.low_battery.resolve_after_passes' => 1]);

    $outcome = fn (string $check, int $seconds, bool $passed) => new CheckOutcome(
        $check, ErrorSeverityEnum::Warning, $this->device->id,
        $passed ? CheckResult::pass() : CheckResult::fail(10, 20), $this->start->addSeconds($seconds),
    );

    (new ApplyCheckOutcomes)->handle([
        $outcome('low_battery', 0, false),
        $outcome('unconfigured_check', 0, false),
        $outcome('low_battery', 60, true),
        $outcome('unconfigured_check', 60, true),
    ]);

    expect(Alert::query()->where('check_name', 'low_battery')->sole()->status)->toBe(AlertStatusEnum::Resolved)
        ->and(Alert::query()->where('check_name', 'unconfigured_check')->sole()->status)->toBe(AlertStatusEnum::Open);
});
