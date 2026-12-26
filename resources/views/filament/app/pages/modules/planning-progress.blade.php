<x-filament-panels::page>
    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    @php
        $evm = $this->getEvmSummary();
        $healthClass = match ($evm['health']) {
            'critical' => 'evm-badge--danger',
            'at_risk' => 'evm-badge--warning',
            default => 'evm-badge--success',
        };
        $spiClass = match (true) {
            $evm['spi'] === null => 'evm-val--muted',
            $evm['spi'] < 0.85 => 'evm-val--danger',
            $evm['spi'] < 0.95 => 'evm-val--warning',
            default => 'evm-val--success',
        };
        $cpiClass = match (true) {
            $evm['cpi'] === null => 'evm-val--muted',
            $evm['cpi'] < 0.85 => 'evm-val--danger',
            $evm['cpi'] < 0.95 => 'evm-val--warning',
            default => 'evm-val--success',
        };
    @endphp

    @push('styles')
        <style>
            .evm-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                padding: 14px 16px;
                margin-bottom: 16px;
            }
            .dark .evm-card {
                background: rgba(30, 41, 59, 0.5);
                border-color: rgba(255, 255, 255, 0.08);
            }
            .evm-header {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                margin-bottom: 12px;
            }
            .evm-title-group {
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .evm-title-icon {
                width: 28px;
                height: 28px;
                border-radius: 7px;
                background: #eff6ff;
                color: #2563eb;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .dark .evm-title-icon {
                background: rgba(37, 99, 235, 0.18);
                color: #60a5fa;
            }
            .evm-title {
                font-size: 13px;
                font-weight: 700;
                color: #0f172a;
                line-height: 1.2;
            }
            .dark .evm-title {
                color: #f8fafc;
            }
            .evm-subtitle {
                font-size: 11px;
                color: #64748b;
            }
            .dark .evm-subtitle {
                color: #94a3b8;
            }
            .evm-badges {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 6px;
            }
            .evm-badge {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                font-size: 11px;
                font-weight: 600;
                padding: 3px 9px;
                border-radius: 999px;
            }
            .evm-badge--success {
                background: #ecfdf5;
                color: #047857;
                border: 1px solid #a7f3d0;
            }
            .dark .evm-badge--success {
                background: rgba(16, 185, 129, 0.14);
                color: #34d399;
                border-color: rgba(16, 185, 129, 0.25);
            }
            .evm-badge--warning {
                background: #fffbeb;
                color: #b45309;
                border: 1px solid #fde68a;
            }
            .dark .evm-badge--warning {
                background: rgba(245, 158, 11, 0.14);
                color: #fbbf24;
                border-color: rgba(245, 158, 11, 0.25);
            }
            .evm-badge--danger {
                background: #fef2f2;
                color: #b91c1c;
                border: 1px solid #fecaca;
            }
            .dark .evm-badge--danger {
                background: rgba(239, 68, 68, 0.14);
                color: #f87171;
                border-color: rgba(239, 68, 68, 0.25);
            }
            .evm-badge--neutral {
                background: #f8fafc;
                color: #475569;
                border: 1px solid #e2e8f0;
            }
            .dark .evm-badge--neutral {
                background: rgba(148, 163, 184, 0.1);
                color: #cbd5e1;
                border-color: rgba(255, 255, 255, 0.08);
            }
            .evm-progress-row {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                gap: 12px;
                margin-bottom: 12px;
            }
            .evm-bar-head {
                display: flex;
                justify-content: space-between;
                font-size: 11px;
                color: #64748b;
                margin-bottom: 4px;
            }
            .dark .evm-bar-head {
                color: #94a3b8;
            }
            .evm-bar-track {
                height: 7px;
                border-radius: 999px;
                background: #e2e8f0;
                overflow: hidden;
            }
            .dark .evm-bar-track {
                background: rgba(255, 255, 255, 0.08);
            }
            .evm-bar-fill {
                height: 100%;
                border-radius: 999px;
                transition: width 0.25s ease;
            }
            .evm-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(118px, 1fr));
                gap: 8px;
            }
            .evm-metric {
                background: #f8fafc;
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                padding: 8px 10px;
            }
            .dark .evm-metric {
                background: rgba(15, 23, 42, 0.45);
                border-color: rgba(255, 255, 255, 0.06);
            }
            .evm-metric-label {
                font-size: 10px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #64748b;
                margin-bottom: 2px;
            }
            .dark .evm-metric-label {
                color: #94a3b8;
            }
            .evm-metric-val {
                font-size: 14px;
                font-weight: 700;
                color: #0f172a;
                letter-spacing: -0.01em;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .dark .evm-metric-val {
                color: #f1f5f9;
            }
            .evm-metric-sub {
                font-size: 10px;
                color: #64748b;
                margin-top: 1px;
            }
            .dark .evm-metric-sub {
                color: #94a3b8;
            }
            .evm-val--success { color: #059669 !important; }
            .dark .evm-val--success { color: #34d399 !important; }
            .evm-val--warning { color: #d97706 !important; }
            .dark .evm-val--warning { color: #fbbf24 !important; }
            .evm-val--danger { color: #dc2626 !important; }
            .dark .evm-val--danger { color: #f87171 !important; }
            .evm-val--muted { color: #64748b !important; }
            .dark .evm-val--muted { color: #94a3b8 !important; }
        </style>
    @endpush

    <div class="evm-card">
        <div class="evm-header">
            <div class="evm-title-group">
                <span class="evm-title-icon" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" style="width:16px;height:16px;">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                    </svg>
                </span>
                <div>
                    <div class="evm-title">Earned Value (EVM) &amp; Schedule Health</div>
                    <div class="evm-subtitle">
                        {{ $evm['completed_tasks'] }} of {{ $evm['task_count'] }} tasks completed &middot; As of {{ $evm['as_of'] }}
                    </div>
                </div>
            </div>

            <div class="evm-badges">
                <span class="evm-badge {{ $healthClass }}">
                    {{ $evm['health_label'] }}
                </span>
                <span class="evm-badge {{ $evm['overdue_tasks'] > 0 ? 'evm-badge--danger' : 'evm-badge--neutral' }}">
                    {{ $evm['overdue_tasks'] }} Overdue {{ \Illuminate\Support\Str::plural('Task', $evm['overdue_tasks']) }}
                </span>
                <span class="evm-badge {{ $evm['slipping_milestones'] > 0 ? 'evm-badge--warning' : 'evm-badge--neutral' }}">
                    {{ $evm['slipping_milestones'] }} Slipping {{ \Illuminate\Support\Str::plural('Milestone', $evm['slipping_milestones']) }}
                </span>
            </div>
        </div>

        <div class="evm-progress-row">
            <div>
                <div class="evm-bar-head">
                    <span>Planned Progress (PV)</span>
                    <strong>{{ number_format($evm['planned_percent'], 1) }}%</strong>
                </div>
                <div class="evm-bar-track">
                    <div class="evm-bar-fill" style="width: {{ min(100, $evm['planned_percent']) }}%; background: #3b82f6;"></div>
                </div>
            </div>
            <div>
                <div class="evm-bar-head">
                    <span>Earned Progress (EV)</span>
                    <strong>{{ number_format($evm['earned_percent'], 1) }}%</strong>
                </div>
                <div class="evm-bar-track">
                    <div class="evm-bar-fill" style="width: {{ min(100, $evm['earned_percent']) }}%; background: #10b981;"></div>
                </div>
            </div>
        </div>

        <div class="evm-grid">
            <div class="evm-metric">
                <div class="evm-metric-label">SPI</div>
                <div class="evm-metric-val {{ $spiClass }}">{{ $evm['spi'] !== null ? number_format($evm['spi'], 2) : '—' }}</div>
                <div class="evm-metric-sub">Schedule Index</div>
            </div>

            @if($evm['show_costs'])
                <div class="evm-metric">
                    <div class="evm-metric-label">CPI</div>
                    <div class="evm-metric-val {{ $cpiClass }}">{{ $evm['cpi'] !== null ? number_format($evm['cpi'], 2) : '—' }}</div>
                    <div class="evm-metric-sub">Cost Index</div>
                </div>
                <div class="evm-metric">
                    <div class="evm-metric-label">BAC</div>
                    <div class="evm-metric-val" title="{{ $evm['formatted']['bac'] }}">{{ $evm['formatted']['bac'] }}</div>
                    <div class="evm-metric-sub">Budget at Completion</div>
                </div>
                <div class="evm-metric">
                    <div class="evm-metric-label">PV</div>
                    <div class="evm-metric-val" title="{{ $evm['formatted']['pv'] }}">{{ $evm['formatted']['pv'] }}</div>
                    <div class="evm-metric-sub">Planned Value</div>
                </div>
                <div class="evm-metric">
                    <div class="evm-metric-label">EV</div>
                    <div class="evm-metric-val" title="{{ $evm['formatted']['ev'] }}">{{ $evm['formatted']['ev'] }}</div>
                    <div class="evm-metric-sub">Earned Value</div>
                </div>
                <div class="evm-metric">
                    <div class="evm-metric-label">AC</div>
                    <div class="evm-metric-val" title="{{ $evm['formatted']['ac'] }}">{{ $evm['formatted']['ac'] }}</div>
                    <div class="evm-metric-sub">Actual Cost</div>
                </div>
                <div class="evm-metric">
                    <div class="evm-metric-label">EAC</div>
                    <div class="evm-metric-val" title="{{ $evm['formatted']['eac'] }}">{{ $evm['formatted']['eac'] }}</div>
                    <div class="evm-metric-sub">Est. at Completion</div>
                </div>
                <div class="evm-metric">
                    <div class="evm-metric-label">VAC</div>
                    <div class="evm-metric-val {{ $evm['vac'] !== null ? ($evm['vac'] < 0 ? 'evm-val--danger' : 'evm-val--success') : 'evm-val--muted' }}" title="{{ $evm['formatted']['vac'] }}">
                        {{ $evm['formatted']['vac'] }}
                    </div>
                    <div class="evm-metric-sub">Variance at Comp.</div>
                </div>
            @else
                <div class="evm-metric">
                    <div class="evm-metric-label">Critical Tasks</div>
                    <div class="evm-metric-val {{ $evm['critical_tasks'] > 0 ? 'evm-val--danger' : 'evm-val--success' }}">{{ $evm['critical_tasks'] }}</div>
                    <div class="evm-metric-sub">Urgent or Overdue</div>
                </div>
            @endif
        </div>
    </div>

    {{ $this->table }}

    {{-- Dialogs must also open on tabs that show no table --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
