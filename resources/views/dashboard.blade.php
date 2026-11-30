<x-layouts::app :title="__('Dashboard')">
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
        <div>
            <flux:heading size="xl" level="1">{{ __('Dashboard') }}</flux:heading>
            <flux:text class="mt-1">{{ __('An overview of the weather station network.') }}</flux:text>
        </div>

        <livewire:fleet-health-stats />

        {{-- One column on phones, three from lg up. Each card stretches to the row's height. --}}
        <div class="grid gap-6 lg:grid-cols-3">
            <livewire:device-status-stats />
            <livewire:firmware-versions />
            <livewire:weather-warnings />
        </div>
    </div>
</x-layouts::app>
