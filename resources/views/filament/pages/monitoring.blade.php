<x-filament-panels::page>
    <x-filament::section heading="Peta Kendaraan Real-time">
        @include('filament.monitoring.fleet-map', ['withList' => true, 'height' => 560])
    </x-filament::section>
</x-filament-panels::page>