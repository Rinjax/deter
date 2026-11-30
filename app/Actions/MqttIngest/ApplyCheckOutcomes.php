<?php

namespace App\Actions\MqttIngest;

use App\Checks\CheckOutcome;
use App\Enums\AlertStatusEnum;
use App\Events\AlertOpenedEvent;
use App\Events\AlertResolvedEvent;
use App\Models\Alert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The alert engine: turns check outcomes into opened, updated and resolved alerts.
 *
 * - Fail, no open alert: open one.
 * - Fail, open alert: count the failure and reset the passes.
 * - Pass, open alert: count the pass; resolve after the check's `resolve_after_passes` in a row
 *   (`checks.{check_name}.resolve_after_passes`, else `checks.resolve_after_passes`).
 * - Pass, no open alert: nothing. The common case, so it costs no writes.
 *
 * Safe to repeat: an outcome is only applied if it is newer than the last one applied
 * for that device and check, so a retried batch changes nothing and an older batch
 * arriving late can't flip an alert backwards. With no open alert, "the last one" is
 * the latest resolved alert, so a late failure can't reopen an alert that has already
 * resolved. Times are compared to the millisecond, so two messages received in the
 * same second both count.
 *
 * A batch is applied in one transaction, with its open alerts locked. A second job
 * for the same alerts (e.g. a readings and a health batch for the same device, both
 * checking delivery latency) waits for the first instead of overwriting its counts.
 * The locks are taken in id order, so two jobs can't each hold what the other needs.
 *
 * Opening and resolving dispatch AlertOpenedEvent / AlertResolvedEvent once the transaction
 * commits, so a batch that fails and is retried announces nothing twice. This class
 * only keeps the alerts table right; what else happens (broadcasting to live front
 * ends, logging, any future notifications) belongs to those events and their listeners
 * in app/Listeners. Repeat failures dispatch nothing, to keep the noise down at 10k devices.
 *
 * If two jobs race to open the same alert, the unique open_key makes the second
 * insert fail. Its transaction rolls back, the job retries, finds the open alert, and
 * updates it instead.
 */
class ApplyCheckOutcomes
{
    /**
     * The batch being applied.
     *
     * @var list<CheckOutcome>
     */
    private array $outcomes = [];

    /**
     * The batch's open alerts, by open_key. Kept up to date as alerts open and resolve.
     *
     * @var array<string, Alert>
     */
    private array $openAlerts = [];

    /**
     * See lastResolvedEvaluationsFor(). Loaded only if a failure has no open alert.
     *
     * @var array<string, CarbonImmutable>|null
     */
    private ?array $lastResolvedEvaluations = null;

    /**
     * @param  list<CheckOutcome>  $outcomes  Oldest first.
     */
    public function handle(array $outcomes): void
    {
        if ($outcomes === []) {
            return;
        }

        DB::transaction(fn () => $this->apply($outcomes));
    }

    /**
     * @param  list<CheckOutcome>  $outcomes
     */
    private function apply(array $outcomes): void
    {
        $this->outcomes = $outcomes;
        $this->openAlerts = $this->lockOpenAlertsFor($outcomes);
        $this->lastResolvedEvaluations = null;

        foreach ($outcomes as $outcome) {
            $key = Alert::openKey($outcome->deviceId, $outcome->checkName);
            $alert = $this->openAlerts[$key] ?? null;

            if ($alert === null) {
                $this->applyWithoutOpenAlert($outcome, $key);
            } else {
                $this->applyToOpenAlert($alert, $outcome, $key);
            }
        }
    }

    /**
     * A pass changes nothing. A failure opens an alert, unless it is a late or retried
     * message from before the last alert for this device and check resolved.
     */
    private function applyWithoutOpenAlert(CheckOutcome $outcome, string $key): void
    {
        if ($outcome->result->passed || ! $this->isNewerThanLastResolved($outcome, $key)) {
            return;
        }

        $this->openAlerts[$key] = $this->open($outcome, $key);
    }

    private function isNewerThanLastResolved(CheckOutcome $outcome, string $key): bool
    {
        $this->lastResolvedEvaluations ??= $this->lastResolvedEvaluationsFor($this->outcomes);
        $lastEvaluatedAt = $this->lastResolvedEvaluations[$key] ?? null;

        return $lastEvaluatedAt === null || $outcome->evaluatedAt > $lastEvaluatedAt;
    }

    /**
     * Skips an outcome the alert has already seen (a late or retried message).
     */
    private function applyToOpenAlert(Alert $alert, CheckOutcome $outcome, string $key): void
    {
        if ($outcome->evaluatedAt <= $alert->last_evaluated_at) {
            return;
        }

        $alert->last_evaluated_at = $outcome->evaluatedAt;

        if ($outcome->result->passed) {
            $this->recordPass($alert, $outcome, $key);
        } else {
            $this->recordFailure($alert, $outcome);
        }
    }

    /**
     * Counts the pass, and resolves the alert once it has passed enough times in a row.
     */
    private function recordPass(Alert $alert, CheckOutcome $outcome, string $key): void
    {
        $alert->consecutive_passes++;

        if ($alert->consecutive_passes < $this->resolveAfterPasses($outcome->checkName)) {
            $alert->save();

            return;
        }

        $this->resolve($alert, $outcome);
        unset($this->openAlerts[$key]);

        // Only needed if already loaded: a later load runs in this transaction, so it sees the resolve.
        if ($this->lastResolvedEvaluations !== null) {
            $this->lastResolvedEvaluations[$key] = $outcome->evaluatedAt;
        }
    }

    /**
     * Counts the failure, starts the passes again, and keeps the latest measurement.
     */
    private function recordFailure(Alert $alert, CheckOutcome $outcome): void
    {
        $alert->failure_count++;
        $alert->consecutive_passes = 0;
        $alert->last_failed_at = $outcome->evaluatedAt;
        $alert->measured_value = $outcome->result->measuredValue;
        $alert->threshold = $outcome->result->threshold;
        $alert->save();
    }

    /**
     * The open alerts for the devices in this batch, by open_key, locked until the
     * transaction ends. One query.
     *
     * @param  list<CheckOutcome>  $outcomes
     * @return array<string, Alert>
     */
    private function lockOpenAlertsFor(array $outcomes): array
    {
        return Alert::query()
            ->where('status', AlertStatusEnum::Open)
            ->whereIn('device_id', $this->deviceIds($outcomes))

            // Aims to lock rows in the same order in every job, so two jobs sharing a device
            // wait for each other instead of deadlocking. MySQL locks rows as it scans the
            // index, before sorting, so this isn't a guarantee: a deadlock rolls the job
            // back and it is retried, which is safe because every ingest step can repeat.
            ->orderBy('id')

            ->lockForUpdate()
            ->get()
            ->keyBy('open_key')
            ->all();
    }

    /**
     * For each device and check in this batch, the time of the last message that counted
     * towards a now-resolved alert, keyed by open_key. One query.
     *
     * A failure at or before this time must not open a new alert: the alert already resolved
     * after seeing newer messages, so the failure is a late or retried message.
     *
     * @param  list<CheckOutcome>  $outcomes
     * @return array<string, CarbonImmutable>
     */
    private function lastResolvedEvaluationsFor(array $outcomes): array
    {
        return Alert::query()
            ->select('device_id', 'check_name')
            ->selectRaw('max(last_evaluated_at) as last_evaluated_at')
            ->where('status', AlertStatusEnum::Resolved)
            ->whereIn('device_id', $this->deviceIds($outcomes))
            ->groupBy('device_id', 'check_name')
            ->get()
            ->mapWithKeys(fn (Alert $alert) => [Alert::openKey($alert->device_id, $alert->check_name) => $alert->last_evaluated_at])
            ->all();
    }

    /**
     * @param  list<CheckOutcome>  $outcomes
     * @return list<int|null>
     */
    private function deviceIds(array $outcomes): array
    {
        return array_values(array_unique(array_map(fn (CheckOutcome $outcome) => $outcome->deviceId, $outcomes)));
    }

    private function resolveAfterPasses(string $checkName): int
    {
        return (int) config("checks.{$checkName}.resolve_after_passes", config('checks.resolve_after_passes'));
    }

    private function open(CheckOutcome $outcome, string $key): Alert
    {
        $alert = Alert::query()->create([
            'device_id' => $outcome->deviceId,
            'check_name' => $outcome->checkName,
            'severity' => $outcome->severity,
            'status' => AlertStatusEnum::Open,
            'open_key' => $key,
            'opened_at' => $outcome->evaluatedAt,
            'last_failed_at' => $outcome->evaluatedAt,
            'last_evaluated_at' => $outcome->evaluatedAt,
            'failure_count' => 1,
            'consecutive_passes' => 0,
            'measured_value' => $outcome->result->measuredValue,
            'threshold' => $outcome->result->threshold,
        ]);

        AlertOpenedEvent::dispatch($alert);

        return $alert;
    }

    private function resolve(Alert $alert, CheckOutcome $outcome): void
    {
        $alert->status = AlertStatusEnum::Resolved;
        $alert->open_key = null;
        $alert->resolved_at = $outcome->evaluatedAt;
        $alert->save();

        AlertResolvedEvent::dispatch($alert);
    }
}
