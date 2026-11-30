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

{{-- Full width on phones, capped from there like the weather warnings card. --}}
<flux:card class="flex w-full max-w-xl flex-col gap-4" data-test="device-status">
    <flux:heading size="xl">{{ __('Device status') }}</flux:heading>

    @if (array_sum(array_column($this->slices, 'count')) === 0)
        <flux:text class="flex h-48 items-center justify-center text-lg">{{ __('No devices yet') }}</flux:text>
    @else
        <div class="flex flex-col items-center gap-6 sm:flex-row">
            {{-- Clicking a slice opens the map filtered to that status, like the links beside it. --}}
            <div
                wire:ignore
                x-data="pieChart(@js($this->slices))"
                class="relative size-48 shrink-0"
            >
                <canvas x-ref="canvas" role="img" aria-label="{{ __('Online and offline devices') }}"></canvas>

                {{-- pointer-events-none so hovering and clicking still reach the chart underneath. --}}
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-3xl font-semibold tabular-nums text-zinc-800 dark:text-white" data-test="device-status-total">
                        {{ number_format(array_sum(array_column($this->slices, 'count'))) }}
                    </span>
                    <flux:text>{{ __('devices') }}</flux:text>
                </div>
            </div>

            <ul class="flex w-full flex-col gap-1">
                @foreach ($this->slices as $slice)
                    <li>
                        <a
                            href="{{ $slice['url'] }}"
                            wire:navigate
                            data-test="{{ $slice['status'] }}-card"
                            class="flex items-center gap-3 rounded-md px-2 py-2 hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-accent dark:hover:bg-zinc-700"
                        >
                            <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $slice['colour'] }}"></span>
                            <flux:text class="flex-1 text-lg">{{ $slice['label'] }}</flux:text>
                            <span class="text-3xl font-semibold tabular-nums text-zinc-800 dark:text-white" data-test="{{ $slice['status'] }}-count">
                                {{ number_format($slice['count']) }}
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</flux:card>
