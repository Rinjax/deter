<?php

use App\Models\Device;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * The most versions given their own slice. The rest share one "Other" slice, so the pie
     * never needs more colours than the palette has.
     */
    public const int MAXIMUM_SLICES = 5;

    /**
     * Distinct colours for the versions in slice order, as [light, dark]. Picked so
     * neighbouring slices stay apart for colour-blind viewers.
     */
    private const COLOURS = [
        ['#257de0', '#338ced'],
        ['#f47230', '#e76624'],
        ['#00b894', '#00a888'],
        ['#f2a600', '#d28e05'],
        ['#ee7fac', '#e24d8b'],
    ];

    /**
     * One slice per version, newest first, then "Other" and "Unknown" when they have devices.
     * The versions shown are the most common ones; they're then ordered by version so the
     * newest is always first.
     *
     * @return list<array{label: string, count: int, colour: string, darkColour: string}>
     */
    #[Computed]
    public function slices(): array
    {
        $counts = Device::query()
            ->toBase()
            ->selectRaw('firmware, count(*) as total')
            ->groupBy('firmware')
            ->pluck('total', 'firmware')
            ->map(fn ($total) => (int) $total);

        // pluck() keys a null firmware as an empty string.
        $unknown = $counts->pull('', 0);

        $shown = $counts->sortDesc()->take(self::MAXIMUM_SLICES)
            ->sortKeysUsing(fn ($a, $b) => version_compare((string) $b, (string) $a));
        $other = $counts->sum() - $shown->sum();

        $slices = $shown->keys()->values()->map(fn ($version, int $index) => [
            'label' => (string) $version,
            'count' => $shown[$version],
            'colour' => self::COLOURS[$index][0],
            'darkColour' => self::COLOURS[$index][1],
        ])->all();

        if ($other > 0) {
            $slices[] = ['label' => __('Other'), 'count' => $other, 'colour' => '#a1a1aa', 'darkColour' => '#71717a'];
        }

        if ($unknown > 0) {
            $slices[] = ['label' => __('Unknown'), 'count' => $unknown, 'colour' => '#52525b', 'darkColour' => '#52525b'];
        }

        return $slices;
    }
}; ?>

{{-- Same layout as the status pie, but the slices aren't links: the map can't filter by firmware. --}}
<flux:card class="flex w-full max-w-xl flex-col gap-4" data-test="firmware-versions">
    <flux:heading size="xl">{{ __('Firmware versions') }}</flux:heading>

    @if ($this->slices === [])
        <flux:text class="flex h-48 items-center justify-center text-lg">{{ __('No devices yet') }}</flux:text>
    @else
        <div class="flex flex-col items-center gap-6 sm:flex-row">
            <div wire:ignore x-data="pieChart(@js($this->slices))" class="relative size-48 shrink-0">
                <canvas x-ref="canvas" role="img" aria-label="{{ __('Devices by firmware version') }}"></canvas>

                {{-- pointer-events-none so hovering still reaches the chart underneath. --}}
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-3xl font-semibold tabular-nums text-zinc-800 dark:text-white" data-test="firmware-total">
                        {{ number_format(array_sum(array_column($this->slices, 'count'))) }}
                    </span>
                    <flux:text>{{ __('devices') }}</flux:text>
                </div>
            </div>

            <ul class="flex w-full flex-col gap-1">
                @foreach ($this->slices as $slice)
                    <li class="flex items-center gap-3 px-2 py-1" data-test="firmware-{{ $slice['label'] }}">
                        <span class="size-3 shrink-0 rounded-full dark:hidden" style="background-color: {{ $slice['colour'] }}"></span>
                        <span class="hidden size-3 shrink-0 rounded-full dark:block" style="background-color: {{ $slice['darkColour'] }}"></span>
                        <flux:text class="flex-1 text-lg">{{ $slice['label'] }}</flux:text>
                        <span class="text-2xl font-semibold tabular-nums text-zinc-800 dark:text-white">{{ number_format($slice['count']) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</flux:card>
