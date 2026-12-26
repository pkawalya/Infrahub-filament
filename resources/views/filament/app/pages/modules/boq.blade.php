<x-filament-panels::page>
    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    {{-- Compact help strip --}}
    <div class="boq-help-strip">
        <span>📋</span>
        <span><strong>Import Items:</strong> Click <kbd>⋯</kbd> on any BOQ → <strong>Bulk Add (Paste)</strong> to paste
            from
            Excel, or <strong>Bulk Upload (File)</strong> to upload a CSV file. Format: Code, Description, Unit, Qty,
            Rate</span>
    </div>

    {{ $this->table }}

    {{-- Dialogs must also open on tabs that show no table --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
