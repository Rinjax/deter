<?php

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    /**
     * Number of devices per status, from one grouped query.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        return Device::query()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * One pie slice per status, each with its count and the map filtered to it.
     *
     * @return list<array{status: string, label: string, colour: string, count: int, url: string}>
     */
    #[Computed]
    public function slices(): array
    {
        return array_map(fn (array $slice) => $slice + [
            'count' => $this->count(DeviceStatusEnum::from($slice['status'])),
            'url' => route('map', ['status' => $slice['status']]),
        ], [
            ['status' => DeviceStatusEnum::Online->value, 'label' => __('Online'), 'colour' => '#22c55e'],
            ['status' => DeviceStatusEnum::Offline->value, 'label' => __('Offline'), 'colour' => '#ef4444'],
        ]);
    }

    public function count(DeviceStatusEnum $status): int
    {
        return $this->counts[$status->value] ?? 0;
    }
}; ?>

<flux:card class="flex flex-col gap-4" data-test="device-status">
    <flux:heading size="lg">{{ __('Device status') }}</flux:heading>

    @php($total = array_sum(array_column($this->slices, 'count')))

    @if ($total === 0)
        <flux:text class="flex flex-1 items-center justify-center">{{ __('No devices yet') }}</flux:text>
    @else
        <div class="flex flex-1 items-center gap-4">
            {{-- Clicking a slice opens the map filtered to that status, like the links beside it. --}}
            <div
                wire:ignore
                x-data="pieChart(@js($this->slices))"
                class="relative size-36 shrink-0"
            >
                <canvas x-ref="canvas" role="img" aria-label="{{ __('Online and offline devices') }}"></canvas>

                {{-- pointer-events-none so hovering and clicking still reach the chart underneath. --}}
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-2xl font-semibold tabular-nums text-zinc-800 dark:text-zinc-100" data-test="device-status-total">
                        {{ number_format($total) }}
                    </span>
                    <flux:text size="sm">{{ __('devices') }}</flux:text>
                </div>
            </div>

            <ul class="flex min-w-0 flex-1 flex-col gap-1">
                @foreach ($this->slices as $slice)
                    <li>
                        <a
                            href="{{ $slice['url'] }}"
                            wire:navigate
                            data-test="{{ $slice['status'] }}-card"
                            class="flex items-center gap-2 rounded-md px-2 py-1.5 hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-accent dark:hover:bg-white/5"
                        >
                            <span class="size-2.5 shrink-0 rounded-full" style="background-color: {{ $slice['colour'] }}"></span>
                            <flux:text class="flex-1">{{ $slice['label'] }}</flux:text>
                            <span class="font-semibold tabular-nums text-zinc-800 dark:text-zinc-100" data-test="{{ $slice['status'] }}-count">
                                {{ number_format($slice['count']) }}
                            </span>
                            <flux:text size="sm" class="w-9 text-right tabular-nums">{{ round($slice['count'] / $total * 100) }}%</flux:text>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</flux:card>
