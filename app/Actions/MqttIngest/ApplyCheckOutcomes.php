<?php

namespace App\Actions\MqttIngest;

use App\Checks\CheckOutcome;
use App\Enums\AlertStatusEnum;
use App\Events\AlertOpened;
use App\Events\AlertResolved;
use App\Models\Alert;
use Illuminate\Support\Facades\Log;

/**
 * The alert engine: turns check outcomes into opened, updated and resolved alerts.
 *
 * - Fail, no open alert: open one.
 * - Fail, open alert: count the failure and reset the passes.
 * - Pass, open alert: count the pass; resolve after the check's `resolve_after_passes` in a row
 *   (`checks.{check_name}.resolve_after_passes`, else `checks.resolve_after_passes`).
 * - Pass, no open alert: nothing. The common case, so it costs no writes.
 *
 * Safe to repeat: an outcome is only applied if it is newer than the alert's
 * last_evaluated_at, so a retried batch changes nothing and an older batch arriving
 * late can't flip an alert backwards. Times are compared to the second, because
 * that's what the database stores.
 *
 * Opening and resolving also dispatch AlertOpened / AlertResolved, which broadcast to
 * live front ends. Repeat failures don't, to keep the noise down at 10k devices.
 *
 * If two jobs race to open the same alert, the unique open_key makes the second
 * insert fail. The job retries, finds the open alert, and updates it instead.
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

        $openAlerts = $this->openAlertsFor($outcomes);

        foreach ($outcomes as $outcome) {
            $key = Alert::openKey($outcome->deviceId, $outcome->checkName);
            $alert = $openAlerts[$key] ?? null;

            if ($alert === null) {
                if (! $outcome->result->passed) {
                    $openAlerts[$key] = $this->open($outcome, $key);
                }

                continue;
            }

            if ($outcome->evaluatedAt->startOfSecond() <= $alert->last_evaluated_at) {
                continue;
            }

            $alert->last_evaluated_at = $outcome->evaluatedAt;

            if ($outcome->result->passed) {
                $alert->consecutive_passes++;

                if ($alert->consecutive_passes >= $this->resolveAfterPasses($outcome->checkName)) {
                    $this->resolve($alert, $outcome);
                    unset($openAlerts[$key]);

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
     * The open alerts for the devices in this batch, by open_key. One query.
     *
     * @param  list<CheckOutcome>  $outcomes
     * @return array<string, Alert>
     */
    private function openAlertsFor(array $outcomes): array
    {
        $deviceIds = array_values(array_unique(array_map(fn (CheckOutcome $outcome) => $outcome->deviceId, $outcomes)));

        return Alert::query()
            ->where('status', AlertStatusEnum::Open)
            ->whereIn('device_id', $deviceIds)
            ->get()
            ->keyBy('open_key')
            ->all();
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

        Log::channel('alerts')->log($outcome->severity->value, 'Alert opened.', [
            'alert_id' => $alert->id,
            'check' => $outcome->checkName,
            'device_id' => $outcome->deviceId,
            'measured_value' => $outcome->result->measuredValue,
            'threshold' => $outcome->result->threshold,
        ]);

        AlertOpened::dispatch($alert);

        return $alert;
    }

    private function resolve(Alert $alert, CheckOutcome $outcome): void
    {
        $alert->status = AlertStatusEnum::Resolved;
        $alert->open_key = null;
        $alert->resolved_at = $outcome->evaluatedAt;
        $alert->save();

        Log::channel('alerts')->info('Alert resolved.', [
            'alert_id' => $alert->id,
            'check' => $alert->check_name,
            'device_id' => $alert->device_id,
            'failure_count' => $alert->failure_count,
        ]);

        AlertResolved::dispatch($alert);
    }
}
