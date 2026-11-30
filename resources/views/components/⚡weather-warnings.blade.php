<?php

use App\Enums\WeatherWarningEnum;
use App\Models\Reading;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * Only readings this recent count, so a warning clears about this long after the
     * weather does, and an offline device's old readings don't keep warning.
     */
    public const int WINDOW_MINUTES = 10;

    /**
     * The most devices listed. The heading still shows the full count.
     */
    public const int MAXIMUM_LISTED = 50;

    /**
     * Devices with a warning in the last WINDOW_MINUTES, by name.
     *
     * One grouped query: the worst values per device in the window, keeping only devices
     * where one of them crosses a threshold.
     *
     * @return list<array{identifier: string, name: string, warnings: list<WeatherWarningEnum>}>
     */
    #[Computed]
    public function devices(): array
    {
        return Reading::query()
            ->toBase()
            ->join('devices', 'devices.id', '=', 'readings.device_id')
            ->where('readings.recorded_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))
            ->groupBy('devices.id', 'devices.device_id', 'devices.name')
            // The thresholds are written in as numbers, not bound: SQLite compares a bound float as text.
            ->havingRaw(sprintf(
                'max(readings.wind_gust_ms) >= %F or min(readings.temperature_celsius) <= %F or max(readings.temperature_celsius) >= %F',
                WeatherWarningEnum::HIGH_WIND_GUST_MS,
                WeatherWarningEnum::FREEZING_CELSIUS,
                WeatherWarningEnum::EXTREME_HEAT_CELSIUS,
            ))
            ->orderBy('devices.name')
            ->get([
                'devices.device_id',
                'devices.name',
                DB::raw('max(readings.wind_gust_ms) as highest_gust'),
                DB::raw('min(readings.temperature_celsius) as lowest_temperature'),
                DB::raw('max(readings.temperature_celsius) as highest_temperature'),
            ])
            ->map(fn (object $row) => [
                'identifier' => $row->device_id,
                'name' => $row->name,
                'warnings' => WeatherWarningEnum::fromWorstValues(
                    $row->highest_gust === null ? null : (float) $row->highest_gust,
                    $row->lowest_temperature === null ? null : (float) $row->lowest_temperature,
                    $row->highest_temperature === null ? null : (float) $row->highest_temperature,
                ),
            ])
            ->all();
    }
}; ?>

{{-- A fixed height, so a long list scrolls inside the card instead of stretching the row. --}}
<flux:card class="flex h-72 flex-col gap-3" data-test="weather-warnings">
    <div class="flex items-center justify-between gap-2">
        <flux:heading size="lg">{{ __('Weather warnings') }}</flux:heading>

        @if ($this->devices !== [])
            <flux:badge color="amber" size="sm" data-test="weather-warnings-count">{{ number_format(count($this->devices)) }}</flux:badge>
        @endif
    </div>

    @if ($this->devices === [])
        <flux:text class="flex flex-1 items-center justify-center">{{ __('No weather warnings') }}</flux:text>
    @else
        <ul class="-mx-2 flex-1 divide-y divide-zinc-100 overflow-y-auto dark:divide-white/5">
            @foreach (array_slice($this->devices, 0, self::MAXIMUM_LISTED) as $device)
                <li wire:key="{{ $device['identifier'] }}">
                    <a
                        href="{{ route('devices.show', $device['identifier']) }}"
                        wire:navigate
                        class="flex items-center justify-between gap-3 rounded-md px-2 py-2 hover:bg-zinc-50 dark:hover:bg-white/5"
                    >
                        <flux:text class="truncate">{{ $device['name'] }}</flux:text>

                        <span class="flex shrink-0 gap-2">
                            @foreach ($device['warnings'] as $warning)
                                <span title="{{ $warning->label() }}" data-test="warning-{{ $warning->value }}">
                                    <flux:icon :name="$warning->icon()" variant="mini" class="{{ $warning->colour() }}" />
                                </span>
                            @endforeach
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        @if (count($this->devices) > self::MAXIMUM_LISTED)
            <flux:text size="sm">{{ __('and :count more', ['count' => number_format(count($this->devices) - self::MAXIMUM_LISTED)]) }}</flux:text>
        @endif
    @endif
</flux:card>
