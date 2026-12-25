<x-filament-panels::page>
    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    <div class="mt-4">
        {{ $this->table }}
    </div>

    {{-- Dialogs must also open on tabs that show no table --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
