<?php

use App\Actions\MqttIngest\RecordLastSeen;
use App\Enums\AlertStatusEnum;
use App\Enums\DeviceStatusEnum;
use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceError;
use Illuminate\Support\Facades\Redis;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * An online device not heard from for this long is counted as stale. Readings arrive
     * every 60 seconds, so this is about five missed readings.
     */
    public const int STALE_AFTER_MINUTES = 5;

    #[Computed]
    public function openAlerts(): int
    {
        return Alert::query()->where('status', AlertStatusEnum::Open)->count();
    }

    #[Computed]
    public function errorsToday(): int
    {
        return DeviceError::query()->where('occurred_at', '>=', now()->subDay())->count();
    }

    /**
     * Uses the low-battery check's threshold, so this matches what opens a low-battery alert.
     * The battery level is the latest health report's, so an offline device keeps its last value.
     */
    #[Computed]
    public function lowBattery(): int
    {
        return Device::query()
            ->where('battery_percent', '<', config('checks.low_battery.threshold_percent'))
            ->count();
    }

    /**
     * Devices on firmware older than the old-firmware check's minimum, so this matches what
     * opens that alert. Counted per version and compared here, because SQL would compare the
     * versions as text (1.10.0 before 1.4.0). There are only ever a few versions.
     */
    #[Computed]
    public function oldFirmware(): int
    {
        $minimum = config('checks.old_firmware.minimum_version');

        return Device::query()
            ->toBase()
            ->whereNotNull('firmware')
            ->selectRaw('firmware, count(*) as total')
            ->groupBy('firmware')
            ->pluck('total', 'firmware')
            ->filter(fn ($total, $firmware) => version_compare((string) $firmware, $minimum, '<'))
            ->sum(fn ($total) => (int) $total);
    }

    /**
     * Online devices whose last message is older than STALE_AFTER_MINUTES: probably gone
     * quiet without sending an offline status.
     *
     * Reads the last-seen times from Redis, where ingest writes them, because
     * devices.last_seen_at is not kept up to date. A device missing from Redis (never
     * heard from, or Redis was cleared) is not counted.
     */
    #[Computed]
    public function stale(): int
    {
        $cutoff = now()->subMinutes(self::STALE_AFTER_MINUTES)->getTimestamp();

        $staleIds = array_map('intval', Redis::zrangebyscore(RecordLastSeen::KEY, '-inf', "({$cutoff}"));

        if ($staleIds === []) {
            return 0;
        }

        // Ints written straight into the SQL, so thousands of ids don't hit the placeholder limit.
        return Device::query()
            ->where('status', DeviceStatusEnum::Online)
            ->whereIntegerInRaw('id', $staleIds)
            ->count();
    }
}; ?>

{{-- Two rows beside the status pie, sharing its height: two across on phones, three from lg up. Not links: there is no page to filter yet. --}}
<div class="grid grid-cols-2 gap-4 lg:grid-cols-3 lg:grid-rows-2">
    @foreach ([
        ['key' => 'open-alerts', 'label' => __('Open alerts'), 'dot' => 'bg-amber-400', 'count' => $this->openAlerts],
        ['key' => 'errors-today', 'label' => __('Errors (24h)'), 'dot' => 'bg-orange-500', 'count' => $this->errorsToday],
        ['key' => 'low-battery', 'label' => __('Low battery'), 'dot' => 'bg-yellow-300', 'count' => $this->lowBattery],
        ['key' => 'stale', 'label' => __('Stale devices'), 'dot' => 'bg-zinc-400', 'count' => $this->stale],
        ['key' => 'old-firmware', 'label' => __('Old firmware'), 'dot' => 'bg-violet-400', 'count' => $this->oldFirmware],
    ] as $card)
        <flux:card class="flex min-h-32 flex-col sm:w-56" data-test="{{ $card['key'] }}-card">
            <div class="flex items-center justify-center gap-2">
                <span class="size-3 rounded-full {{ $card['dot'] }}"></span>
                <flux:text class="text-lg">{{ $card['label'] }}</flux:text>
            </div>

            <div class="flex flex-1 items-center justify-center text-5xl font-semibold tabular-nums text-zinc-800 dark:text-white" data-test="{{ $card['key'] }}-count">
                {{ number_format($card['count']) }}
            </div>
        </flux:card>
    @endforeach
</div>
