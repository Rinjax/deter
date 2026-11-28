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

    public function count(DeviceStatusEnum $status): int
    {
        return $this->counts[$status->value] ?? 0;
    }
}; ?>

{{-- Square cards: two across on phones, a fixed 14rem from sm up so they stay square on wide screens. --}}
<div class="grid grid-cols-2 gap-4 sm:flex sm:flex-wrap">
    @foreach ([
        ['status' => DeviceStatusEnum::Online, 'label' => __('Online devices'), 'dot' => 'bg-green-400'],
        ['status' => DeviceStatusEnum::Offline, 'label' => __('Offline devices'), 'dot' => 'bg-red-500'],
    ] as $card)
        <a
            href="{{ route('map', ['status' => $card['status']->value]) }}"
            wire:navigate
            data-test="{{ $card['status']->value }}-card"
            class="aspect-square rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent sm:w-56"
        >
            <flux:card class="flex h-full flex-col transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-700">
                <div class="flex items-center justify-center gap-2">
                    <span class="size-3 rounded-full {{ $card['dot'] }}"></span>
                    <flux:text class="text-lg">{{ $card['label'] }}</flux:text>
                </div>

                <div class="flex flex-1 items-center justify-center text-6xl font-semibold tabular-nums text-zinc-800 dark:text-white" data-test="{{ $card['status']->value }}-count">
                    {{ number_format($this->count($card['status'])) }}
                </div>
            </flux:card>
        </a>
    @endforeach
</div>
