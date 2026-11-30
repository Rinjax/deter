<?php

use App\Models\Device;
use App\Support\DeviceHealthColour;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Device $device;

    /**
     * The three tiles along the top. A missing value shows as a dash in a grey badge.
     *
     * @return list<array{key: string, label: string, icon: string, value: string, colour: string}>
     */
    #[Computed]
    public function health(): array
    {
        $device = $this->device;

        return [
            [
                'key' => 'battery',
                'label' => __('Battery'),
                'icon' => 'battery-50',
                'value' => $device->battery_percent === null ? '—' : $device->battery_percent.'%',
                'colour' => $device->battery_percent === null ? 'zinc' : DeviceHealthColour::battery($device->battery_percent),
            ],
            [
                'key' => 'signal',
                'label' => __('Signal'),
                'icon' => 'signal',
                'value' => $device->rssi_dbm === null ? '—' : $device->rssi_dbm.' dBm',
                'colour' => $device->rssi_dbm === null ? 'zinc' : DeviceHealthColour::signal($device->rssi_dbm),
            ],
            [
                'key' => 'firmware',
                'label' => __('Firmware'),
                'icon' => 'cpu-chip',
                'value' => $device->firmware ?? '—',
                'colour' => $device->firmware === null ? 'zinc' : DeviceHealthColour::firmware($device->firmware),
            ],
        ];
    }

    /**
     * The two lists under the tiles, by heading. A time has its `value` as e.g. "5 minutes ago"
     * and its `detail` as the date and time; anything else has just a `value`.
     *
     * @return array<string, list<array{label: string, icon: string, value: string, detail?: string}>>
     */
    #[Computed]
    public function sections(): array
    {
        $device = $this->device;
        $time = fn (string $label, string $icon, ?CarbonImmutable $time) => $time === null
            ? ['label' => $label, 'icon' => $icon, 'value' => '—']
            : ['label' => $label, 'icon' => $icon, 'value' => $time->diffForHumans(), 'detail' => $time->format('j M Y, H:i').' UTC'];

        return [
            __('Device') => [
                ['label' => __('Device ID'), 'icon' => 'finger-print', 'value' => $device->device_id],
                ['label' => __('Location'), 'icon' => 'map-pin', 'value' => number_format($device->latitude, 4).', '.number_format($device->longitude, 4)],
                ['label' => __('Elevation'), 'icon' => 'arrow-trending-up', 'value' => $device->elevation_meters === null ? '—' : $device->elevation_meters.' m'],
                $time(__('Provisioned'), 'calendar', $device->created_at),
            ],
            __('Activity') => [
                $time(__('Last seen'), 'clock', $device->last_seen_at),
                $time(__('Status changed'), 'arrow-path', $device->status_changed_at),
                $time(__('Health reported'), 'heart', $device->health_reported_at),
                [
                    'label' => __('Uptime'),
                    'icon' => 'bolt',
                    'value' => $device->uptime_seconds === null
                        ? '—'
                        : CarbonInterval::seconds($device->uptime_seconds)->cascade()->forHumans(['short' => true, 'parts' => 2]),
                ],
            ],
        ];
    }
}; ?>

<flux:card class="flex flex-col gap-5" data-test="device-details">
    <flux:heading size="lg">{{ __('Details') }}</flux:heading>

    <div class="grid grid-cols-3 gap-3">
        @foreach ($this->health as $tile)
            <div class="flex flex-col gap-2 rounded-lg bg-zinc-50 p-3 dark:bg-white/5" data-test="{{ $tile['key'] }}">
                <flux:text size="sm" class="flex items-center gap-1.5">
                    <flux:icon :name="$tile['icon']" variant="micro" />
                    {{ $tile['label'] }}
                </flux:text>

                <div>
                    <flux:badge :color="$tile['colour']" class="tabular-nums" data-test="{{ $tile['key'] }}-badge" data-colour="{{ $tile['colour'] }}">
                        {{ $tile['value'] }}
                    </flux:badge>
                </div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
        @foreach ($this->sections as $heading => $rows)
            <div class="flex flex-col gap-1">
                <flux:text size="sm" class="font-medium uppercase tracking-wide">{{ $heading }}</flux:text>

                <dl class="divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($rows as $row)
                        <div class="flex items-start justify-between gap-4 py-2 text-sm">
                            <dt class="flex items-center gap-2 text-zinc-500 dark:text-zinc-400">
                                <flux:icon :name="$row['icon']" variant="micro" />
                                {{ $row['label'] }}
                            </dt>

                            <dd class="text-right">
                                <div class="text-zinc-800 dark:text-zinc-100">{{ $row['value'] }}</div>
                                @isset($row['detail'])
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $row['detail'] }}</div>
                                @endisset
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endforeach
    </div>
</flux:card>
