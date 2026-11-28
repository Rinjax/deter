<x-layouts::app :title="$device->name">
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <flux:link :href="route('map')" wire:navigate class="inline-flex w-fit items-center gap-1 text-sm">
                <flux:icon.arrow-left variant="micro" class="inline" />
                <span>{{ __('Back to map') }}</span>
            </flux:link>

            <div class="flex items-center gap-3">
                <flux:heading size="xl" level="1">{{ $device->name }}</flux:heading>
                <flux:badge size="sm" :color="$device->status === App\Enums\DeviceStatusEnum::Online ? 'green' : 'red'">
                    {{ ucfirst($device->status->value) }}
                </flux:badge>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <livewire:current-weather :device="$device" />
            <livewire:device-details :device="$device" />
        </div>

        <livewire:device-health-charts :device="$device" />

        <livewire:device-hourly-readings :device="$device" />
    </div>
</x-layouts::app>
