<x-layouts::app :title="__('Dashboard')">
    <div class="flex flex-col gap-6">
        <flux:heading size="xl" level="1">{{ __('Dashboard') }}</flux:heading>

        <livewire:device-status-stats />
        <livewire:fleet-health-stats />
        <livewire:weather-warnings />
    </div>
</x-layouts::app>
