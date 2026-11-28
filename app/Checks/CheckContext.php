<?php

namespace App\Checks;

use App\Models\Device;
use App\Models\DeviceHealthReport;
use App\Models\Reading;
use App\Mqtt\MessageParser\IncomingMessage;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a check gets for one message: the message, plus its device and that device's
 * earlier readings and health reports, for checks that compare with the past.
 *
 * The lookups are shared by every check and message in the batch (see BatchHistory),
 * so a check can use them freely without adding a query per message.
 */
final readonly class CheckContext
{
    public function __construct(
        public IncomingMessage $message,
        private BatchHistory $history,
    ) {}

    /**
     * A context with a history of its own, for checking a single message.
     */
    public static function for(IncomingMessage $message): self
    {
        return new self($message, new BatchHistory([$message]));
    }

    /**
     * The device as stored now. For a health report the ingest job has already copied the
     * report onto the device, so compare with previousHealthReports() instead.
     */
    public function device(): ?Device
    {
        return $this->history->device($this->message->deviceId);
    }

    /**
     * The device's readings from before this message, newest first.
     *
     * @return Collection<int, Reading>
     */
    public function previousReadings(int $limit = 1): Collection
    {
        return $this->history->before($this->message, 'readings', 'recorded_at', $limit);
    }

    /**
     * The device's health reports from before this message, newest first.
     *
     * @return Collection<int, DeviceHealthReport>
     */
    public function previousHealthReports(int $limit = 1): Collection
    {
        return $this->history->before($this->message, 'healthReports', 'reported_at', $limit);
    }
}
