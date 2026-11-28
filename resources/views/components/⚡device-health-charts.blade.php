<?php

use App\Models\Device;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    private const HOURS = 48;

    public Device $device;

    /**
     * Battery and signal from the device's health reports in the 48 hours up to its latest one,
     * oldest first. Counted back from its latest report, not from now, like the hourly table.
     * Times are Unix milliseconds, for the chart.
     *
     * @return array{battery: list<array{x: int, y: int|null}>, signal: list<array{x: int, y: int|null}>}
     */
    #[Computed]
    public function series(): array
    {
        $latest = $this->device->healthReports()->max('reported_at');

        if ($latest === null) {
            return ['battery' => [], 'signal' => []];
        }

        $reports = $this->device->healthReports()
            ->where('reported_at', '>', CarbonImmutable::parse($latest)->subHours(self::HOURS))
            ->orderBy('reported_at')
            ->toBase()
            ->get(['reported_at', 'battery_percent', 'rssi_dbm']);

        $points = fn (string $column) => $reports->map(fn (object $report) => [
            'x' => CarbonImmutable::parse($report->reported_at)->getTimestampMs(),
            'y' => $report->{$column} === null ? null : (int) $report->{$column},
        ])->values()->all();

        return ['battery' => $points('battery_percent'), 'signal' => $points('rssi_dbm')];
    }

    /**
     * What each chart shows. The threshold is the check's, so the dashed line matches what alerts.
     *
     * @return array<string, array{title: string, empty: string, options: array<string, mixed>}>
     */
    #[Computed]
    public function charts(): array
    {
        return [
            'battery' => [
                'title' => __('Battery'),
                'empty' => __('No battery level reported. The station may be mains powered.'),
                'options' => [
                    'label' => __('Battery'),
                    'unit' => '%',
                    'colour' => '#22c55e',
                    'threshold' => (int) config('checks.low_battery.threshold_percent'),
                    'min' => 0,
                    'max' => 100,
                ],
            ],
            'signal' => [
                'title' => __('Signal strength'),
                'empty' => __('No signal strength reported.'),
                'options' => [
                    'label' => __('Signal'),
                    'unit' => ' dBm',
                    'colour' => '#3b82f6',
                    'threshold' => (int) config('checks.weak_signal.threshold_dbm'),
                ],
            ],
        ];
    }

    /**
     * Whether a series has any values. A mains-powered station sends no battery level.
     *
     * @param  list<array{x: int, y: int|null}>  $points
     */
    public function hasValues(array $points): bool
    {
        return collect($points)->contains(fn (array $point) => $point['y'] !== null);
    }
}; ?>

<div class="grid gap-6 lg:grid-cols-2" data-test="health-charts">
    @foreach ($this->charts as $key => $chart)
        <flux:card class="flex flex-col gap-4" wire:key="{{ $key }}">
            <div class="flex items-baseline justify-between gap-4">
                <flux:heading size="lg">{{ $chart['title'] }}</flux:heading>
                <flux:text class="text-sm">{{ __('Last 48 hours, times in UTC') }}</flux:text>
            </div>

            @if ($this->hasValues($this->series[$key]))
                <div wire:ignore x-data="healthChart(@js($this->series[$key]), @js($chart['options']))" class="relative h-56">
                    <canvas x-ref="canvas" role="img" aria-label="{{ $chart['title'] }}"></canvas>
                </div>
            @elseif ($this->series[$key] === [])
                <flux:text>{{ __('No health reports yet.') }}</flux:text>
            @else
                <flux:text>{{ $chart['empty'] }}</flux:text>
            @endif
        </flux:card>
    @endforeach
</div>
