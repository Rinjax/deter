<x-layouts::app :title="__('Map')">
    {{-- At least one screen tall (less the main area's p-6 / lg:p-8 padding), so the map can fill what is left. --}}
    <div class="flex min-h-[calc(100dvh-3rem)] w-full flex-col lg:min-h-[calc(100dvh-4rem)]">
        <livewire:device-map />
    </div>
</x-layouts::app>
