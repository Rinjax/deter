<x-layouts::app :title="__('Old firmware')">
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
        <div class="flex flex-col gap-2">
            <flux:link :href="route('dashboard')" wire:navigate class="inline-flex w-fit items-center gap-1 text-sm">
                <flux:icon.arrow-left variant="micro" class="inline" />
                <span>{{ __('Back to dashboard') }}</span>
            </flux:link>

            <flux:heading size="xl" level="1">{{ __('Old firmware') }}</flux:heading>
            <flux:text>
                {{ __('Devices on firmware older than :version, the minimum the old firmware check allows.', ['version' => config('checks.old_firmware.minimum_version')]) }}
            </flux:text>
        </div>

        <livewire:old-firmware-devices />
    </div>
</x-layouts::app>
