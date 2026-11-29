<?php

namespace App\Actions\MqttIngest;

use App\Checks\RunMessageChecks;

/**
 * Runs the checks on a batch and applies their outcomes to the alerts.
 *
 * Must come after the step that stores the batch: checks that compare with history
 * expect the batch's own rows to be in the tables already (see BatchHistory).
 */
class ApplyMessageChecks implements IngestStepInterface
{
    public function __construct(
        private readonly RunMessageChecks $runMessageChecks,
        private readonly ApplyCheckOutcomes $applyCheckOutcomes,
    ) {}

    public function handle(array $messages): void
    {
        $this->applyCheckOutcomes->handle($this->runMessageChecks->handle($messages));
    }
}
