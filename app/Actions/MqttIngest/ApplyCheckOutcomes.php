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
        $openAlerts = $this->lockOpenAlertsFor($outcomes);

        /** @var array<string, CarbonImmutable>|null $lastResolvedEvaluations Loaded only if a failure has no open alert. */
        $lastResolvedEvaluations = null;

        foreach ($outcomes as $outcome) {
            $key = Alert::openKey($outcome->deviceId, $outcome->checkName);
            $alert = $openAlerts[$key] ?? null;

            if ($alert === null) {
                if ($outcome->result->passed) {
                    continue;
                }

                $lastResolvedEvaluations ??= $this->lastResolvedEvaluationsFor($outcomes);
                $lastEvaluatedAt = $lastResolvedEvaluations[$key] ?? null;

                if ($lastEvaluatedAt === null || $outcome->evaluatedAt > $lastEvaluatedAt) {
                    $openAlerts[$key] = $this->open($outcome, $key);
                }

                continue;
            }

            if ($outcome->evaluatedAt <= $alert->last_evaluated_at) {
                continue;
            }

            $alert->last_evaluated_at = $outcome->evaluatedAt;

            if ($outcome->result->passed) {
                $alert->consecutive_passes++;

                if ($alert->consecutive_passes >= $this->resolveAfterPasses($outcome->checkName)) {
                    $this->resolve($alert, $outcome);
                    unset($openAlerts[$key]);

                    if ($lastResolvedEvaluations !== null) {
                        $lastResolvedEvaluations[$key] = $outcome->evaluatedAt;
                    }

                    continue;
                }
            } else {
                $alert->failure_count++;
                $alert->consecutive_passes = 0;
                $alert->last_failed_at = $outcome->evaluatedAt;
                $alert->measured_value = $outcome->result->measuredValue;
                $alert->threshold = $outcome->result->threshold;
            }

            $alert->save();
        }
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
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('open_key')
            ->all();
    }

    /**
     * When each device and check in this batch was last evaluated by an alert that has
     * since resolved, by open_key. One query.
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
