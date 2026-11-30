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
     * Matches what opens an old firmware alert. See Device::onOldFirmware().
     */
    #[Computed]
    public function oldFirmware(): int
    {
        return Device::query()->onOldFirmware()->count();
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

{{-- A row of tiles along the top of the dashboard: two across on phones, five from lg up. A tile with a url links to a list of those devices; the others have no page yet. --}}
<div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
    @foreach ([
        ['key' => 'open-alerts', 'label' => __('Open alerts'), 'dot' => 'bg-amber-400', 'count' => $this->openAlerts, 'url' => null],
        ['key' => 'errors-today', 'label' => __('Errors (24h)'), 'dot' => 'bg-orange-500', 'count' => $this->errorsToday, 'url' => null],
        ['key' => 'low-battery', 'label' => __('Low battery'), 'dot' => 'bg-yellow-300', 'count' => $this->lowBattery, 'url' => null],
        ['key' => 'stale', 'label' => __('Stale devices'), 'dot' => 'bg-zinc-400', 'count' => $this->stale, 'url' => null],
        ['key' => 'old-firmware', 'label' => __('Old firmware'), 'dot' => 'bg-violet-400', 'count' => $this->oldFirmware, 'url' => route('devices.old-firmware')],
    ] as $card)
        @if ($card['url'])
            <a href="{{ $card['url'] }}" wire:navigate class="group rounded-xl focus-visible:outline-2 focus-visible:outline-accent" data-test="{{ $card['key'] }}-link">
        @endif

        {{-- A red border and glow when the count isn't zero, so a problem stands out. --}}
        <flux:card
            class="flex h-full flex-col gap-2 p-4! {{ $card['count'] > 0 ? 'border-red-500/70! shadow-lg shadow-red-500/15' : '' }} {{ $card['url'] ? 'transition group-hover:bg-zinc-50 dark:group-hover:bg-white/15' : '' }}"
            data-test="{{ $card['key'] }}-card"
        >
            <div class="flex items-center gap-2">
                <span class="size-2 rounded-full {{ $card['dot'] }}"></span>
                <flux:text size="sm" class="font-medium">{{ $card['label'] }}</flux:text>

                @if ($card['url'])
                    <flux:icon.chevron-right variant="micro" class="ms-auto text-zinc-400" />
                @endif
            </div>

            <div class="text-3xl font-semibold tabular-nums {{ $card['count'] === 0 ? 'text-zinc-400 dark:text-zinc-500' : 'text-zinc-800 dark:text-zinc-100' }}" data-test="{{ $card['key'] }}-count">
                {{ number_format($card['count']) }}
            </div>
        </flux:card>

        @if ($card['url'])
            </a>
        @endif
    @endforeach
</div>
