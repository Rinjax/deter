<?php

use App\Enums\WeatherConditionEnum;
use App\Models\Device;
use App\Models\Reading;
use App\Support\Compass;
use App\Support\TemperatureColour;
use App\Support\WindColour;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Device $device;

    #[Computed]
    public function reading(): ?Reading
    {
        return $this->device->readings()->latest('recorded_at')->first();
    }

    #[Computed]
    public function condition(): ?WeatherConditionEnum
    {
        return $this->reading === null ? null : WeatherConditionEnum::fromReading($this->reading);
    }

    public function measurement(?float $value, string $unit): string
    {
        return $value === null ? '—' : number_format($value, 1).$unit;
    }
}; ?>

<flux:card class="flex flex-col gap-6" data-test="current-weather">
    <div class="flex items-baseline justify-between gap-4">
        <flux:heading size="lg">{{ __('Current weather') }}</flux:heading>

        @if ($this->reading)
            <flux:text class="text-sm" title="{{ $this->reading->recorded_at->format('j M Y, H:i') }} UTC">
                {{ $this->reading->recorded_at->format('H:i') }} UTC · {{ $this->reading->recorded_at->diffForHumans() }}
            </flux:text>
        @endif
    </div>

    @if ($this->reading)
        <div class="flex items-center gap-5">
            <flux:icon :name="$this->condition->icon()" class="size-16 text-zinc-700 dark:text-zinc-200" />

            <div>
                <div class="text-5xl font-semibold tabular-nums {{ TemperatureColour::classes($this->reading->temperature_celsius) }}" data-test="current-temperature">
                    {{ $this->measurement($this->reading->temperature_celsius, '°C') }}
                </div>
                <flux:text class="text-lg">{{ $this->condition->label() }}</flux:text>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div class="flex flex-col gap-1">
                <flux:text class="flex items-center gap-1.5"><flux:icon.droplets variant="mini" /> {{ __('Humidity') }}</flux:text>
                <span class="text-xl font-medium tabular-nums text-zinc-800 dark:text-white">
                    {{ $this->reading->humidity_percent === null ? '—' : number_format($this->reading->humidity_percent).'%' }}
                </span>
            </div>

            <div class="flex flex-col gap-1">
                <flux:text class="flex items-center gap-1.5"><flux:icon.wind variant="mini" /> {{ __('Wind') }}</flux:text>
                <span class="text-xl font-medium tabular-nums {{ WindColour::classes($this->reading->wind_speed_ms) }}" data-test="current-wind">
                    {{ $this->measurement($this->reading->wind_speed_ms, ' m/s') }}
                </span>
                @if ($this->reading->wind_direction_deg !== null)
                    <flux:text class="flex items-center gap-1 text-sm">
                        {{-- Wind direction is where the wind comes from, so the arrow points the opposite way: where it is blowing. --}}
                        <flux:icon.navigation-2 variant="micro" style="transform: rotate({{ ($this->reading->wind_direction_deg + 180) % 360 }}deg)" />
                        {{ __('from :point', ['point' => Compass::point($this->reading->wind_direction_deg)]) }}
                    </flux:text>
                @endif
            </div>

            <div class="flex flex-col gap-1">
                <flux:text class="flex items-center gap-1.5"><flux:icon.wind variant="mini" /> {{ __('Gusts') }}</flux:text>
                <span class="text-xl font-medium tabular-nums {{ WindColour::classes($this->reading->wind_gust_ms) }}" data-test="current-gusts">
                    {{ $this->measurement($this->reading->wind_gust_ms, ' m/s') }}
                </span>
            </div>
        </div>
    @else
        <flux:text>{{ __('No readings yet.') }}</flux:text>
    @endif
</flux:card>
