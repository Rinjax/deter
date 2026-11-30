<?php

use App\Enums\DeviceStatusEnum;
use App\Models\Device;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public const int PER_PAGE = 25;

    /**
     * Oldest firmware first is what most needs updating, but versions sort wrongly as text
     * (1.10.0 before 1.4.0), so they are listed by name instead.
     *
     * @return LengthAwarePaginator<int, Device>
     */
    #[Computed]
    public function devices(): LengthAwarePaginator
    {
        return Device::query()->onOldFirmware()->orderBy('name')->paginate(self::PER_PAGE);
    }
}; ?>

<flux:card class="flex flex-col gap-4" data-test="old-firmware-devices">
    @if ($this->devices->isEmpty())
        <flux:text class="py-8 text-center">{{ __('Every device is on the minimum firmware or newer.') }}</flux:text>
    @else
        <div class="overflow-x-auto">
            <flux:table :paginate="$this->devices">
                <flux:table.columns>
                    <flux:table.column>{{ __('Station') }}</flux:table.column>
                    <flux:table.column>{{ __('Device ID') }}</flux:table.column>
                    <flux:table.column>{{ __('Firmware') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Health reported') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->devices as $device)
                        {{-- The whole row opens the device. The name is also a real link, for the keyboard and screen readers. --}}
                        <flux:table.row
                            wire:key="{{ $device->id }}"
                            x-on:click="Livewire.navigate(@js(route('devices.show', $device->device_id)))"
                            class="cursor-pointer hover:bg-zinc-50 dark:hover:bg-white/5"
                            data-test="device-row-{{ $device->device_id }}"
                        >
                            <flux:table.cell variant="strong">
                                <a href="{{ route('devices.show', $device->device_id) }}" wire:navigate x-on:click.stop class="focus-visible:outline-2 focus-visible:outline-accent">
                                    {{ $device->name }}
                                </a>
                            </flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $device->device_id }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge color="red" size="sm">{{ $device->firmware }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$device->status === DeviceStatusEnum::Online ? 'green' : 'red'">
                                    {{ ucfirst($device->status->value) }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                {{ $device->health_reported_at?->diffForHumans() ?? '—' }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @endif
</flux:card>
