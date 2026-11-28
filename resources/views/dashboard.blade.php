<x-layouts::app :title="__('Dashboard')">
    <div class="flex flex-col gap-6">
        <flux:heading size="xl" level="1">{{ __('Dashboard') }}</flux:heading>

        {{-- Side by side from lg up; both stretch to the taller one's height. --}}
        <div class="flex flex-col gap-6 lg:flex-row">
            <livewire:device-status-stats />
            <livewire:fleet-health-stats />
        </div>
        <div class="flex flex-col gap-6 lg:flex-row">
            <livewire:weather-warnings />
            <livewire:firmware-versions />
        </div>
    </div>
</x-layouts::app>
