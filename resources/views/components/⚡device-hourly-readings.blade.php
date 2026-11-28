<?php

use App\Models\Device;
use App\Models\HourlyReading;
use App\Support\Compass;
use App\Support\TemperatureColour;
use App\Support\WindColour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    private const HOURS = 12;

    public Device $device;

    /**
     * The 12 hours up to and including the device's latest hour, newest first.
     * Counted back from its latest data, not from now, so offline devices still show their history.
     *
     * @return Collection<int, HourlyReading>
     */
    #[Computed]
    public function hours(): Collection
    {
        $latestHour = $this->device->hourlyReadings()->max('hour');

        if ($latestHour === null) {
            return collect();
        }

        return $this->device->hourlyReadings()
            ->where('hour', '>', CarbonImmutable::parse($latestHour)->subHours(self::HOURS))
            ->orderByDesc('hour')
            ->get();
    }

    public function measurement(?float $value, string $unit = ''): string
    {
        return $value === null ? '—' : number_format($value, 1).$unit;
    }
}; ?>

<flux:card class="flex flex-col gap-4" data-test="hourly-readings">
    <div class="flex items-baseline justify-between gap-4">
        <flux:heading size="lg">{{ __('Last 12 hours') }}</flux:heading>
        <flux:text class="text-sm">{{ __('Hourly averages, times in UTC') }}</flux:text>
    </div>

    @if ($this->hours->isEmpty())
        <flux:text>{{ __('No hourly readings yet.') }}</flux:text>
    @else
        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Hour') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Temperature') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Min / max') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Humidity') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Wind') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Max gust') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Direction') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Readings') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->hours as $hour)
                        <flux:table.row wire:key="{{ $hour->hour->timestamp }}">
                            <flux:table.cell variant="strong">{{ $hour->hour->format('j M H:i') }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                <span class="{{ TemperatureColour::classes($hour->temperature_celsius_avg) }}">{{ $this->measurement($hour->temperature_celsius_avg, '°C') }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                <span class="{{ TemperatureColour::classes($hour->temperature_celsius_min) }}">{{ $this->measurement($hour->temperature_celsius_min) }}</span>
                                / <span class="{{ TemperatureColour::classes($hour->temperature_celsius_max) }}">{{ $this->measurement($hour->temperature_celsius_max, '°C') }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                {{ $hour->humidity_percent_avg === null ? '—' : number_format($hour->humidity_percent_avg).'%' }}
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                <span class="{{ WindColour::classes($hour->wind_speed_ms_avg) }}">{{ $this->measurement($hour->wind_speed_ms_avg, ' m/s') }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                <span class="{{ WindColour::classes($hour->wind_gust_ms_max) }}">{{ $this->measurement($hour->wind_gust_ms_max, ' m/s') }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                {{ $hour->wind_direction_deg_avg === null ? '—' : Compass::point($hour->wind_direction_deg_avg).' ('.$hour->wind_direction_deg_avg.'°)' }}
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $hour->reading_count }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @endif
</flux:card>
