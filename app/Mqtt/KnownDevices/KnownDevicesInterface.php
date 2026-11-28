<?php

namespace App\Mqtt\KnownDevices;

use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

/**
 * The set of provisioned devices the listener accepts messages from:
 * device ID ('ws-00042') → devices.id (42).
 *
 * The listener command and the parser depend on this interface, not on a class,
 * so the storage can change without touching them. To switch implementation,
 * change the class in #[Bind], e.g. to a Redis-backed version if holding the
 * map in each listener's memory becomes too much.
 *
 * A singleton, so the command and the parser share one instance.
 */
#[Bind(InMemoryKnownDevices::class)]
#[Singleton]
interface KnownDevicesInterface
{
    /**
     * Reload the devices from the database.
     *
     * @return int The number of devices loaded.
     */
    public function refresh(): int;

    /**
     * Reload the devices if they are due a refresh.
     *
     * @return int|null The number of devices loaded, or null if it wasn't due.
     */
    public function refreshIfDue(): ?int;

    /**
     * The devices.id for a device ID, or null if it isn't provisioned.
     */
    public function idFor(string $deviceIdentifier): ?int;

    /**
     * How many devices are currently known.
     */
    public function count(): int;
}
