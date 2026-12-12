<x-filament-panels::page>
    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    {{-- Styles live in resources/css/filament/app/modules/ (cached with the theme). --}}

    {{-- Pipeline Bar --}}
    @php
        $pipeline = $this->activeTab === 'rfis' ? $this->getRfiPipeline() : $this->getSubmittalPipeline();
    @endphp
    <div class="rfi-pipeline">
        @foreach($pipeline as $pipe)
            <div class="rfi-pipe-item" style="background:{{ $pipe['bg'] }};color:{{ $pipe['color'] }};">
                <div class="rfi-pipe-count">{{ $pipe['count'] }}</div>
                <div class="rfi-pipe-label">{{ $pipe['label'] }}</div>
            </div>
        @endforeach
    </div>

    {{-- Overdue RFI Alert --}}
    @if($this->activeTab === 'rfis')
        @php
            $overdueTotal = (int) $this->rfiCounts()->overdue;
            $overdueRfis = $overdueTotal ? $this->record->rfis()
                ->whereIn('status', ['open', 'under_review'])
                ->where('due_date', '<', now())->orderBy('due_date')->limit(10)->pluck('rfi_number') : collect();
        @endphp
        @if($overdueTotal > 0)
            <div class="rfi-overdue-alert">
                <svg style="width:16px;height:16px;flex-shrink:0;" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <strong>{{ $overdueTotal }} overdue RFI{{ $overdueTotal > 1 ? 's' : '' }}:</strong>
                {{ $overdueRfis->join(', ') }}{{ $overdueTotal > $overdueRfis->count() ? ' and '.($overdueTotal - $overdueRfis->count()).' more (use the Overdue filter)' : '' }}
            </div>
        @endif
    @endif

    {{-- Tab Switcher --}}
    <div class="rfi-tab-wrap">
        <button wire:click="$set('activeTab', 'rfis')"
            class="rfi-tab-btn {{ $this->activeTab === 'rfis' ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" />
            </svg>
            RFIs
            @php $rfiCount = (int) $this->rfiCounts()->total @endphp
            @if($rfiCount > 0)
                <span class="rfi-tab-badge"
                    style="{{ $this->activeTab === 'rfis' ? 'background:rgba(255,255,255,0.2);color:white;' : 'background:#eef2ff;color:#4f46e5;' }}">{{ $rfiCount }}</span>
            @endif
        </button>
        <button wire:click="$set('activeTab', 'submittals')"
            class="rfi-tab-btn {{ $this->activeTab === 'submittals' ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
            </svg>
            Submittals
            @php $subCount = (int) $this->submittalCounts()->total @endphp
            @if($subCount > 0)
                <span class="rfi-tab-badge"
                    style="{{ $this->activeTab === 'submittals' ? 'background:rgba(255,255,255,0.2);color:white;' : 'background:#f0f9ff;color:#0284c7;' }}">{{ $subCount }}</span>
            @endif
        </button>
        <button wire:click="$set('activeTab', 'register')"
            class="rfi-tab-btn {{ $this->activeTab === 'register' ? 'active' : '' }}" title="How long each party takes, and what they are holding now">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
            </svg>
            Turnaround register
        </button>
    </div>

    @if($this->activeTab === 'register')
        @include('filament.app.pages.modules.partials.turnaround-register', ['reg' => $this->getRegister()])
    @else
        {{ $this->table }}
    @endif
</x-filament-panels::page>