<?php

use App\Actions\MqttIngest\ApplyCheckOutcomes;
use App\Checks\CheckOutcome;
use App\Checks\CheckResult;
use App\Enums\AlertStatusEnum;
use App\Enums\ErrorSeverityEnum;
use App\Models\Alert;
use App\Models\Device;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

beforeEach(function () {
    config(['checks.resolve_after_passes' => 3]);
    $this->device = Device::factory()->create();
    $this->start = CarbonImmutable::parse('2026-11-28 12:00:00');
});

/**
 * A delivery-latency outcome $seconds after the test's start time.
 */
function latencyOutcome(int $deviceId, CarbonImmutable $start, int $seconds, bool $passed): CheckOutcome
{
    return new CheckOutcome(
        checkName: 'delivery_latency',
        severity: ErrorSeverityEnum::Warning,
        deviceId: $deviceId,
        result: $passed ? CheckResult::pass() : CheckResult::fail(184, 120),
        evaluatedAt: $start->addSeconds($seconds),
    );
}

test('passing with no open alert writes nothing', function () {
    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0, passed: true)]);

    expect(Alert::query()->count())->toBe(0);
});

test('a failure opens an alert and logs it', function () {
    $logger = Mockery::spy(LoggerInterface::class);
    Log::shouldReceive('channel')->with('alerts')->andReturn($logger);

    (new ApplyCheckOutcomes)->handle([latencyOutcome($this->device->id, $this->start, 0, passed: false)]);

    expect(Alert::query()->sole())
        ->status->toBe(AlertStatusEnum::Open)
        ->open_key->toBe("{$this->device->id}:delivery_latency")
        ->opened_at->getTimestamp()->toBe($this->start->getTimestamp())
        ->failure_count->toBe(1)
        ->measured_value->toBe(184.0)
        ->threshold->toBe(120.0);
    $logger->shouldHaveReceived('log')->with('warning', 'Alert opened.', Mockery::any())->once();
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
    Alert::factory()->resolved()->create(['device_id' => $this->device->id]);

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
