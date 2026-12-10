@php
    // Colour of the current menu group, used by the main stat card on project pages.
    $nav = \App\Filament\App\Support\ProjectNavigation::class;
    $accent = $nav::ACCENTS[$nav::groupOf(\Livewire\Livewire::current()) ?? ''] ?? $nav::ACCENTS[''];
@endphp
<style>.fi-main { --ih-accent-from: {{ $accent[1] }}; --ih-accent-to: {{ $accent[2] }}; }</style>
