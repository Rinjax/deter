<?php

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    /**
     * Only show devices with this status (`?status=online`). Empty, or anything unknown, shows every device.
     */
    #[Url]
    public string $status = '';

    #[Computed]
    public function statusFilter(): ?DeviceStatusEnum
    {
        return DeviceStatusEnum::tryFrom($this->status);
    }

    /**
     * Each device's position and status, for the map.
     *
     * @return list<array{identifier: string, name: string, latitude: float, longitude: float, status: string}>
     */
    #[Computed]
    public function devices(): array
    {
        return Device::query()
            ->when($this->statusFilter, fn ($query, DeviceStatusEnum $status) => $query->where('status', $status))
            ->toBase()
            ->get(['device_id', 'name', 'latitude', 'longitude', 'status'])
            ->map(fn (object $device) => [
                'identifier' => $device->device_id,
                'name' => $device->name,
                'latitude' => (float) $device->latitude,
                'longitude' => (float) $device->longitude,
                'status' => $device->status,
            ])
            ->all();
    }

    #[Computed]
    public function onlineCount(): int
    {
        return collect($this->devices)->where('status', DeviceStatusEnum::Online->value)->count();
    }
}; ?>

<div class="flex flex-1 flex-col gap-3">
    <div class="flex items-baseline justify-between">
        <div class="flex items-center gap-3">
            <flux:heading size="lg">{{ __('Map') }}</flux:heading>

            @if ($this->statusFilter)
                <flux:badge size="sm" :color="$this->statusFilter === DeviceStatusEnum::Online ? 'green' : 'red'">
                    {{ $this->statusFilter === DeviceStatusEnum::Online ? __('Online only') : __('Offline only') }}
                </flux:badge>
                <flux:link :href="route('map')" wire:navigate class="text-sm">{{ __('Show all') }}</flux:link>
            @endif
        </div>

        <flux:text>
            {{ __(':total devices, :online online', ['total' => count($this->devices), 'online' => $this->onlineCount]) }}
        </flux:text>
    </div>

    <div
        wire:ignore
        x-data="deviceMap(@js($this->devices), @js(route('devices.show', '__device__')))"
        class="device-map z-0 min-h-96 w-full flex-1 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700"
    ></div>
</div>
