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

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <a href="{{ route('map', ['status' => DeviceStatusEnum::Online->value]) }}" wire:navigate data-test="online-card" class="rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
        <flux:card class="h-full transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-700">
            <div class="flex items-center gap-2">
                <span class="size-2.5 rounded-full bg-green-400"></span>
                <flux:text>{{ __('Online devices') }}</flux:text>
            </div>
            <flux:heading size="xl" class="mt-2" data-test="online-count">{{ number_format($this->count(DeviceStatusEnum::Online)) }}</flux:heading>
        </flux:card>
    </a>

    <a href="{{ route('map', ['status' => DeviceStatusEnum::Offline->value]) }}" wire:navigate data-test="offline-card" class="rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
        <flux:card class="h-full transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-700">
            <div class="flex items-center gap-2">
                <span class="size-2.5 rounded-full bg-red-500"></span>
                <flux:text>{{ __('Offline devices') }}</flux:text>
            </div>
            <flux:heading size="xl" class="mt-2" data-test="offline-count">{{ number_format($this->count(DeviceStatusEnum::Offline)) }}</flux:heading>
        </flux:card>
    </a>
</div>
