<?php

namespace App\Mqtt\KnownDevices;

use App\Models\Device;
use Carbon\CarbonImmutable;

/**
 * KnownDevices held in a PHP array in each listener's memory.
 *
 * Reloaded every REFRESH_INTERVAL_SECONDS, so a newly added device is accepted
 * within a minute. At 10,000 devices this is about 3.7 MB, and a lookup is one
 * array access.
 */
class InMemoryKnownDevices implements KnownDevicesInterface
{
    public const REFRESH_INTERVAL_SECONDS = 60;

    /**
     * @var array<string, int>
     */
    private array $idsByDeviceIdentifier = [];

    private ?CarbonImmutable $refreshedAt = null;

    public function refresh(): int
    {
        /** @var array<string, int> $ids */
        $ids = Device::query()->pluck('id', 'device_id')->all();

        $this->idsByDeviceIdentifier = $ids;
        $this->refreshedAt = CarbonImmutable::now();

        return count($ids);
    }

    /**
     * Due once REFRESH_INTERVAL_SECONDS have passed since the last load.
     */
    public function refreshIfDue(): ?int
    {
        if ($this->refreshedAt?->addSeconds(self::REFRESH_INTERVAL_SECONDS)->isFuture()) {
            return null;
        }

        return $this->refresh();
    }

    public function idFor(string $deviceIdentifier): ?int
    {
        return $this->idsByDeviceIdentifier[$deviceIdentifier] ?? null;
    }

    public function count(): int
    {
        return count($this->idsByDeviceIdentifier);
    }
}
