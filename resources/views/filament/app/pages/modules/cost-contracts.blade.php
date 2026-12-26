<x-filament-panels::page>
    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    {{-- Payment Waterfall --}}
    @php
        $cs = $this->getContractSummary();
        $fmt = fn($v) => \App\Support\CurrencyHelper::formatCompact($v);
    @endphp
    @if($cs['total'] > 0)
        <div class="cc-waterfall">
            <div class="cc-wf-item">
                <div class="cc-wf-label">Original</div>
                <div class="cc-wf-val" style="color:var(--fi-accent, #1d4ed8);">{{ $fmt($cs['original']) }}</div>
            </div>
            <div class="cc-wf-item">
                <div class="cc-wf-label">Revised</div>
                <div class="cc-wf-val" style="color:#d97706;">{{ $fmt($cs['revised']) }}</div>
            </div>
            <div class="cc-wf-item">
                <div class="cc-wf-label">Paid</div>
                <div class="cc-wf-val" style="color:#059669;">{{ $fmt($cs['paid']) }}</div>
            </div>
            <div class="cc-wf-item">
                <div class="cc-wf-label">Retainage</div>
                <div class="cc-wf-val" style="color:#9333ea;">{{ $fmt($cs['retainage']) }}</div>
            </div>
            <div class="cc-wf-item">
                <div class="cc-wf-label">Balance</div>
                <div class="cc-wf-val" style="color:#ef4444;">{{ $fmt($cs['balance']) }}</div>
            </div>
        </div>

        {{-- Progress Bar --}}
        <div class="cc-progress-wrap">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                <span class="text-xs font-bold text-slate-800 dark:text-slate-100">Payment Progress</span>
                <span style="font-size:18px;font-weight:800;color:#059669;">{{ $cs['paid_percent'] }}%</span>
            </div>
            <div class="cc-progress-bar">
                <div class="cc-progress-fill"
                    style="width:{{ min(100, $cs['paid_percent']) }}%;background:linear-gradient(90deg,#10b981,#059669);">
                </div>
            </div>
            <div class="cc-progress-meta">
                <span>{{ $cs['active'] }} active · {{ $cs['completed'] }} completed</span>
                <span>{{ $cs['total'] }} contracts</span>
            </div>
        </div>
    @endif

    {{-- Certificate Expiry Alerts --}}
    @php
        $certs = \App\Models\Certificate::where('cde_project_id', $this->record->id)->get();
        $expired = $certs->filter(fn($c) => $c->isExpired());
        $expiring = $certs->filter(fn($c) => $c->isExpiringSoon() && !$c->isExpired());
    @endphp
    @if($expired->isNotEmpty())
        <div class="cert-alert-strip danger">
            <span>⚠️</span>
            <span><strong>{{ $expired->count() }} certificate{{ $expired->count() > 1 ? 's' : '' }} expired:</strong>
                {{ $expired->pluck('name')->join(', ') }}
            </span>
        </div>
    @endif
    @if($expiring->isNotEmpty())
        <div class="cert-alert-strip warn">
            <span>⏰</span>
            <span><strong>{{ $expiring->count() }} certificate{{ $expiring->count() > 1 ? 's' : '' }} expiring
                    soon:</strong>
                {{ $expiring->map(fn($c) => $c->name . ' (' . $c->daysUntilExpiry() . 'd)')->join(', ') }}
            </span>
        </div>
    @endif

    @php($waiting = $this->pendingVariations())
    @if ($waiting->isNotEmpty())
        <x-filament::section heading="Variations waiting for a decision" compact style="margin-bottom:16px;">
            <div class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($waiting as $co)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $co->co_number }} · {{ \App\Support\CurrencyHelper::format($co->amount ?? 0) }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Str::limit($co->title, 90) }} · {{ $co->contract?->contract_number }} · {{ $co->requester?->name }}</div>
                        </div>
                        @if ($this->canOnProject('approve_variation') && (int) $co->requested_by !== (int) auth()->id())
                            {{ ($this->decideVariationAction)(['variation' => $co->id]) }}
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    {{ $this->table }}

    {{-- Dialogs must also open on tabs that show no table --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
