<?php

use App\Models\Device;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Device $device;

    /**
     * Label => display value. Missing values show as a dash.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function details(): array
    {
        $device = $this->device;
        $time = fn (?CarbonImmutable $time) => $time === null
            ? '—'
            : $time->format('j M Y, H:i').' UTC ('.$time->diffForHumans().')';

        return [
            __('Device ID') => $device->device_id,
            __('Location') => number_format($device->latitude, 4).', '.number_format($device->longitude, 4),
            __('Elevation') => $device->elevation_meters === null ? '—' : $device->elevation_meters.' m',
            __('Last seen') => $time($device->last_seen_at),
            __('Status changed') => $time($device->status_changed_at),
            __('Battery') => $device->battery_percent === null ? '—' : $device->battery_percent.'%',
            __('Signal') => $device->rssi_dbm === null ? '—' : $device->rssi_dbm.' dBm',
            __('Firmware') => $device->firmware ?? '—',
            __('Uptime') => $device->uptime_seconds === null
                ? '—'
                : CarbonInterval::seconds($device->uptime_seconds)->cascade()->forHumans(['short' => true, 'parts' => 2]),
            __('Health reported') => $time($device->health_reported_at),
            __('Provisioned') => $time($device->created_at),
        ];
    }
}; ?>

<flux:card class="flex flex-col gap-4">
    <flux:heading size="lg">{{ __('Details') }}</flux:heading>

    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
        @foreach ($this->details as $label => $value)
            <dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
            <dd class="text-zinc-800 dark:text-white">{{ $value }}</dd>
        @endforeach
    </dl>
</flux:card>
