<?php

namespace Database\Seeders;

use App\Models\Device;
use Illuminate\Database\Seeder;

class DeviceSeeder extends Seeder
{
    /**
     * Number of devices to provision.
     */
    public const DEVICE_COUNT = 100;

    /**
     * Provision devices with predictable IDs (ws-00001, ws-00002, ...) so the
     * simulator can publish as them. Unknown device IDs are rejected on ingest.
     */
    public function run(): void
    {
        Device::factory()
            ->count(self::DEVICE_COUNT)
            ->withHealth()
            ->withMixedStatus()
            ->sequence(fn ($sequence) => [
                'device_id' => sprintf('ws-%05d', $sequence->index + 1),
            ])
            ->create();
    }
}
