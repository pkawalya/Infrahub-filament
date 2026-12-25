<x-filament-panels::page>

    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    {{ $this->table }}

    {{-- Dialogs must also open on tabs that show no table --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
