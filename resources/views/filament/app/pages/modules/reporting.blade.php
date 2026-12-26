<x-filament-panels::page>

    @include('filament.app.pages.modules.partials.stat-cards', ['stats' => $this->getStats()])

    {{-- ── Printable Packs Strip ── --}}
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:10px 14px;margin-bottom:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
        <div style="display:flex;align-items:center;gap:8px;">
            <svg fill="none" viewBox="0 0 24 24" stroke="#1d4ed8" stroke-width="1.75" style="width:16px;height:16px;">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5zm-3 0h.008v.008H15V10.5z" />
            </svg>
            <span style="font-size:12px;font-weight:700;color:#1e293b;">Printable Packs</span>
            <span style="font-size:11px;color:#64748b;">A4 print-ready PDF reports</span>
        </div>
        <div style="display:flex;align-items:center;flex-wrap:wrap;gap:8px;">
            <a href="{{ route('projects.executive-report', ['project' => $this->record, 'from' => $this->dateFrom, 'to' => $this->dateTo]) }}"
                target="_blank" rel="noopener"
                style="display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#1d4ed8;color:#fff;border-radius:7px;font-size:11px;font-weight:600;text-decoration:none;">
                Executive Pack (PDF)
            </a>
            @if($this->mayRead('financial'))
                <a href="{{ route('projects.commercial-report', ['project' => $this->record, 'from' => $this->dateFrom, 'to' => $this->dateTo]) }}"
                    target="_blank" rel="noopener"
                    style="display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#fff;color:#1d4ed8;border:1px solid #bfdbfe;border-radius:7px;font-size:11px;font-weight:600;text-decoration:none;">
                    Commercial Pack (PDF)
                </a>
            @endif
            @if($this->record->hasModule('sheq'))
                <a href="{{ route('projects.sheq-report', $this->record) }}"
                    target="_blank" rel="noopener"
                    style="display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#fff;color:#0f766e;border:1px solid #99f6e4;border-radius:7px;font-size:11px;font-weight:600;text-decoration:none;">
                    SHEQ Safety Pack (PDF)
                </a>
            @endif
        </div>
    </div>

    {{-- ── Report Selector & Date Range Toolbar ── --}}
    <div class="rpt-toolbar">
        <div class="mod-tabs" style="flex:1">
            @foreach(['summary' => 'Summary', 'evm' => 'EVM & Schedule', 'sheq' => 'SHEQ Compliance', 'financial' => 'Financial', 'tasks' => 'Tasks', 'documents' => 'Documents', 'contracts' => 'Contracts', 'safety' => 'Safety', 'rfis' => 'RFIs'] as $key => $label)
                @continue(! $this->mayRead($key))
                <button wire:click="$set('activeReport', '{{ $key }}')"
                    class="mod-tab {{ $this->activeReport === $key ? 'active' : '' }}">{{ $label }}</button>
            @endforeach
        </div>
        <div style="display:flex;align-items:center;gap:6px;">
            <label>From</label>
            <input type="date" wire:model.live="dateFrom" value="{{ $this->dateFrom }}">
            <label>To</label>
            <input type="date" wire:model.live="dateTo" value="{{ $this->dateTo }}">
        </div>
        <button class="rpt-export-btn" wire:click="exportReport('{{ $this->activeReport }}')" title="Export CSV">
            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            Export CSV
        </button>
    </div>

    {{-- ════════════════════════════════════════════ --}}
    {{-- SUMMARY REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'summary')
        @php $rpt = $this->getProjectSummaryReport(); @endphp

        {{-- RAG Health --}}
        <div class="rpt-grid-4">
            @foreach($rpt['health'] as $h)
                @php $ragC = ['green' => ['#dcfce7', '#16a34a'], 'amber' => ['#fef3c7', '#d97706'], 'red' => ['#fef2f2', '#dc2626']][$h['status']] ?? ['#f1f5f9', '#64748b']; @endphp
                <div style="padding:10px 14px;border-radius:8px;background:{{ $ragC[0] }};border:1px solid {{ $ragC[1] }}22;">
                    <div style="display:flex;align-items:center;gap:5px;margin-bottom:3px;">
                        <span class="rpt-rag-dot" style="background:{{ $ragC[1] }};"></span>
                        <span
                            style="font-size:11px;font-weight:700;color:{{ $ragC[1] }};text-transform:uppercase;">{{ $h['dimension'] }}</span>
                    </div>
                    <div style="font-size:11px;color:#64748b;">{{ $h['detail'] }}</div>
                </div>
            @endforeach
        </div>

        {{-- Task Breakdown + Progress Ring --}}
        <div class="rpt-grid-2">
            <div class="rpt-card">
                <div class="rpt-card-title"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12" />
                    </svg> Task Status</div>
                @if($rpt['total_tasks'] === 0)
                    <div style="text-align:center;padding:2rem;color:#9ca3af;font-size:12px;">No tasks yet</div>
                @else
                    @php $barColors = ['to_do' => '#94a3b8', 'in_progress' => '#3b82f6', 'review' => '#f59e0b', 'done' => '#10b981', 'blocked' => '#ef4444'];
                    $barLabels = ['to_do' => 'To Do', 'in_progress' => 'In Progress', 'review' => 'Review', 'done' => 'Done', 'blocked' => 'Blocked']; @endphp
                    @foreach($rpt['task_breakdown'] as $s => $c)
                        @php $pct = $rpt['total_tasks'] > 0 ? round(($c / $rpt['total_tasks']) * 100) : 0; @endphp
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                            <span
                                style="width:80px;font-size:11px;font-weight:600;color:#6b7280;text-align:right;">{{ $barLabels[$s] ?? ucfirst($s) }}</span>
                            <div class="rpt-bar-track" style="flex:1;">
                                <div class="rpt-bar-fill"
                                    style="width:{{ max($pct, ($c > 0 ? 8 : 0)) }}%;background:{{ $barColors[$s] ?? '#6b7280' }};">
                                    @if($pct > 15){{ $pct }}%@endif</div>
                            </div>
                            <span style="width:30px;font-size:12px;font-weight:700;color:#374151;text-align:center;">{{ $c }}</span>
                        </div>
                    @endforeach
                @endif
            </div>
            <div class="rpt-card" style="text-align:center;">
                <div class="rpt-card-title" style="justify-content:center;"><svg fill="none" viewBox="0 0 24 24"
                        stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6a7.5 7.5 0 107.5 7.5h-7.5V6z" />
                    </svg> Overall Completion</div>
                @php $donePct = $rpt['total_tasks'] > 0 ? round(($rpt['task_breakdown']['done'] / $rpt['total_tasks']) * 100) : 0;
                    $circ = 314.159;
                    $off = $circ - ($donePct / 100) * $circ;
                $pColor = $donePct >= 75 ? '#10b981' : ($donePct >= 40 ? '#f59e0b' : '#3b82f6'); @endphp
                <div style="position:relative;width:120px;height:120px;margin:0 auto 1rem;">
                    <svg viewBox="0 0 120 120" width="120" height="120" style="transform:rotate(-90deg);">
                        <circle fill="none" stroke="#e5e7eb" stroke-width="10" cx="60" cy="60" r="50" />
                        <circle fill="none" stroke="{{ $pColor }}" stroke-width="10" stroke-linecap="round" cx="60" cy="60"
                            r="50" stroke-dasharray="{{ $circ }}" stroke-dashoffset="{{ $off }}" />
                    </svg>
                    <div
                        style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;">
                        <span style="font-size:1.75rem;font-weight:800;color:#111827;">{{ $donePct }}%</span>
                        <span style="font-size:10px;color:#6b7280;text-transform:uppercase;">Complete</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Module Summary + Milestones --}}
        <div class="rpt-grid-2">
            <div class="rpt-card">
                <div class="rpt-card-title"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6z" />
                    </svg> Module Health</div>
                <table class="rpt-mini-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th>Module</th>
                            <th>Total</th>
                            <th>Open</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rpt['module_summary'] as $m)
                            <tr>
                                <td>{{ $m['icon'] }}</td>
                                <td style="font-weight:600;">{{ $m['module'] }}</td>
                                <td style="font-weight:700;">{{ $m['total'] }}</td>
                                <td style="font-weight:600;color:{{ ($m['open'] ?? 0) > 0 ? '#f59e0b' : '#10b981' }};">
                                    {{ $m['open'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3 3v1.5M3 21v-6m0 0l2.77-.693a9 9 0 016.208.682l.108.054a9 9 0 006.086.71l3.114-.732a48.524 48.524 0 01-.005-10.499l-3.11.732a9 9 0 01-6.085-.711l-.108-.054a9 9 0 00-6.208-.682L3 4.5M3 15V4.5" />
                    </svg> Milestones</div>
                @forelse($rpt['milestones'] as $ms)
                    @php $dotC = match ($ms['status']) { 'completed' => '#10b981', 'in_progress' => '#3b82f6', 'delayed' => '#ef4444', default => '#9ca3af'}; @endphp
                    <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid #f3f4f6;">
                        <span class="rpt-rag-dot" style="background:{{ $dotC }};"></span>
                        <span style="flex:1;font-size:12px;font-weight:600;">{{ $ms['title'] }}</span>
                        <span class="rpt-badge"
                            style="background:{{ $dotC }}15;color:{{ $dotC }};">{{ str_replace('_', ' ', $ms['status']) }}</span>
                        <span style="font-size:11px;color:#6b7280;">{{ $ms['target'] ?? '—' }}@if($ms['is_late']) <span
                        style="color:#ef4444;">⚠ Late</span>@endif</span>
                    </div>
                @empty
                    <div style="text-align:center;padding:1.5rem;color:#9ca3af;font-size:12px;">No milestones</div>
                @endforelse
            </div>
        </div>

        {{-- Monthly Trend --}}
        @php $maxT = max(1, max(array_column($rpt['trend'], 'tasks_completed')), max(array_column($rpt['trend'], 'logs'))); @endphp
        <div class="rpt-grid-2">
            <div class="rpt-card">
                <div class="rpt-card-title">Tasks Completed · 6 Months</div>
                <div style="display:flex;align-items:flex-end;gap:4px;height:60px;">
                    @foreach($rpt['trend'] as $t)
                        <div style="flex:1;display:flex;flex-direction:column;align-items:center;">
                            <div style="width:100%;background:var(--fi-accent, #1d4ed8);border-radius:3px 3px 0 0;height:{{ max(2, ($t['tasks_completed'] / $maxT) * 50) }}px;"
                                title="{{ $t['tasks_completed'] }}"></div>
                            <div style="font-size:8px;color:#94a3b8;margin-top:2px;">{{ $t['label'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Daily Logs · 6 Months</div>
                <div style="display:flex;align-items:flex-end;gap:4px;height:60px;">
                    @foreach($rpt['trend'] as $t)
                        <div style="flex:1;display:flex;flex-direction:column;align-items:center;">
                            <div style="width:100%;background:#0891b2;border-radius:3px 3px 0 0;height:{{ max(2, ($t['logs'] / $maxT) * 50) }}px;"
                                title="{{ $t['logs'] }}"></div>
                            <div style="font-size:8px;color:#94a3b8;margin-top:2px;">{{ $t['label'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- EVM & SCHEDULE REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'evm')
        @php
            $evm = $this->getEvmReport();
            $healthColors = [
                'on_track' => ['#dcfce7', '#15803d'],
                'at_risk' => ['#fef3c7', '#b45309'],
                'critical' => ['#fee2e2', '#dc2626'],
            ][$evm['health']] ?? ['#f1f5f9', '#475569'];
            $spiColor = $evm['spi'] === null ? '#64748b' : ($evm['spi'] >= 0.95 ? '#16a34a' : ($evm['spi'] >= 0.85 ? '#d97706' : '#dc2626'));
            $cpiColor = $evm['cpi'] === null ? '#64748b' : ($evm['cpi'] >= 0.95 ? '#16a34a' : ($evm['cpi'] >= 0.85 ? '#d97706' : '#dc2626'));
        @endphp

        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:10px 14px;border-radius:8px;margin-bottom:12px;background:{{ $healthColors[0] }};border:1px solid {{ $healthColors[1] }}33;">
            <div style="display:flex;align-items:center;gap:8px;">
                <span class="rpt-rag-dot" style="background:{{ $healthColors[1] }};"></span>
                <span style="font-size:12px;font-weight:700;color:{{ $healthColors[1] }};">EVM &amp; Schedule Health: {{ $evm['health_label'] }}</span>
            </div>
            <span style="font-size:11px;color:#475569;">As of {{ $evm['as_of'] }} · {{ $evm['completed_tasks'] }}/{{ $evm['task_count'] }} tasks completed</span>
        </div>

        {{-- Schedule KPIs (visible to everyone) --}}
        <div class="rpt-grid-4">
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ $spiColor }};">{{ $evm['spi'] !== null ? number_format($evm['spi'], 2) : '—' }}</div>
                <div class="rpt-kpi-label">SPI (Schedule Index)</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#1d4ed8;">{{ number_format($evm['planned_percent'], 1) }}% / {{ number_format($evm['earned_percent'], 1) }}%</div>
                <div class="rpt-kpi-label">Planned vs Earned</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ $evm['overdue_tasks'] > 0 ? '#dc2626' : '#16a34a' }};">{{ $evm['overdue_tasks'] }}</div>
                <div class="rpt-kpi-label">Overdue Tasks</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ $evm['slipping_milestones'] > 0 ? '#dc2626' : '#16a34a' }};">{{ $evm['slipping_milestones'] }}</div>
                <div class="rpt-kpi-label">Slipping Milestones</div>
            </div>
        </div>

        {{-- Planned vs Earned Progress Bars --}}
        <div class="rpt-card">
            <div class="rpt-card-title">Planned vs Earned Progress</div>
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                <span style="width:90px;font-size:11px;font-weight:600;color:#6b7280;text-align:right;">Planned</span>
                <div class="rpt-bar-track" style="flex:1;">
                    <div class="rpt-bar-fill" style="width:{{ max(0, min(100, $evm['planned_percent'])) }}%;background:#64748b;">
                        @if($evm['planned_percent'] > 12){{ number_format($evm['planned_percent'], 1) }}%@endif
                    </div>
                </div>
                <span style="width:45px;font-size:12px;font-weight:700;color:#334155;">{{ number_format($evm['planned_percent'], 1) }}%</span>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                <span style="width:90px;font-size:11px;font-weight:600;color:#6b7280;text-align:right;">Earned</span>
                <div class="rpt-bar-track" style="flex:1;">
                    <div class="rpt-bar-fill" style="width:{{ max(0, min(100, $evm['earned_percent'])) }}%;background:#1d4ed8;">
                        @if($evm['earned_percent'] > 12){{ number_format($evm['earned_percent'], 1) }}%@endif
                    </div>
                </div>
                <span style="width:45px;font-size:12px;font-weight:700;color:#1d4ed8;">{{ number_format($evm['earned_percent'], 1) }}%</span>
            </div>
        </div>

        {{-- Monetary EVM Figures (gated by see_costs) --}}
        @if($evm['can_see_costs'])
            <div class="rpt-grid-4">
                <div class="rpt-kpi">
                    <div class="rpt-kpi-value">{{ \App\Support\CurrencyHelper::formatCompact($evm['bac']) }}</div>
                    <div class="rpt-kpi-label">BAC (Budget at Completion)</div>
                </div>
                <div class="rpt-kpi">
                    <div class="rpt-kpi-value" style="color:#475569;">{{ \App\Support\CurrencyHelper::formatCompact($evm['pv']) }}</div>
                    <div class="rpt-kpi-label">PV (Planned Value)</div>
                </div>
                <div class="rpt-kpi">
                    <div class="rpt-kpi-value" style="color:#1d4ed8;">{{ \App\Support\CurrencyHelper::formatCompact($evm['ev']) }}</div>
                    <div class="rpt-kpi-label">EV (Earned Value)</div>
                </div>
                <div class="rpt-kpi">
                    <div class="rpt-kpi-value" style="color:#dc2626;">{{ \App\Support\CurrencyHelper::formatCompact($evm['ac']) }}</div>
                    <div class="rpt-kpi-label">AC (Actual Cost)</div>
                </div>
            </div>
            <div class="rpt-grid-3">
                <div class="rpt-kpi">
                    <div class="rpt-kpi-value" style="color:{{ $cpiColor }};">{{ $evm['cpi'] !== null ? number_format($evm['cpi'], 2) : '—' }}</div>
                    <div class="rpt-kpi-label">CPI (Cost Performance Index)</div>
                </div>
                <div class="rpt-kpi">
                    <div class="rpt-kpi-value">{{ $evm['eac'] !== null ? \App\Support\CurrencyHelper::formatCompact($evm['eac']) : '—' }}</div>
                    <div class="rpt-kpi-label">EAC (Estimate at Completion)</div>
                </div>
                <div class="rpt-kpi">
                    <div class="rpt-kpi-value" style="color:{{ ($evm['vac'] ?? 0) < 0 ? '#dc2626' : '#16a34a' }};">{{ $evm['vac'] !== null ? \App\Support\CurrencyHelper::formatCompact($evm['vac']) : '—' }}</div>
                    <div class="rpt-kpi-label">VAC (Variance at Completion)</div>
                </div>
            </div>
        @endif

        <div class="rpt-grid-2">
            <div class="rpt-card">
                <div class="rpt-card-title" style="color:#dc2626;">Overdue Tasks ({{ $evm['overdue_tasks'] }})</div>
                @if(empty($evm['overdue_list']))
                    <div style="text-align:center;padding:1.25rem;color:#9ca3af;font-size:12px;">No overdue tasks</div>
                @else
                    <table class="rpt-mini-table">
                        <thead><tr><th>Task</th><th>Assignee</th><th>Due</th><th>Late</th></tr></thead>
                        <tbody>
                            @foreach($evm['overdue_list'] as $ot)
                                <tr>
                                    <td style="font-weight:600;">{{ Str::limit($ot['title'], 36) }}</td>
                                    <td>{{ $ot['assignee'] }}</td>
                                    <td style="font-size:11px;">{{ $ot['due'] }}</td>
                                    <td style="color:#dc2626;font-weight:700;">{{ $ot['days_overdue'] }}d</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title" style="color:#d97706;">Slipping Milestones ({{ $evm['slipping_milestones'] }})</div>
                @if(empty($evm['slipping_milestone_list']))
                    <div style="text-align:center;padding:1.25rem;color:#9ca3af;font-size:12px;">No slipping milestones</div>
                @else
                    <table class="rpt-mini-table">
                        <thead><tr><th>Milestone</th><th>Target</th><th>Status</th><th>Late</th></tr></thead>
                        <tbody>
                            @foreach($evm['slipping_milestone_list'] as $ms)
                                <tr>
                                    <td style="font-weight:600;">{{ Str::limit($ms['name'], 36) }}</td>
                                    <td style="font-size:11px;">{{ $ms['target'] }}</td>
                                    <td><span class="rpt-badge" style="background:#fef2f2;color:#dc2626;">{{ str_replace('_', ' ', $ms['status']) }}</span></td>
                                    <td style="color:#dc2626;font-weight:700;">{{ $ms['days_late'] }}d</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- SHEQ COMPLIANCE REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'sheq')
        @php $sheq = $this->getSheqReport(); @endphp

        <div class="rpt-grid-4">
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#1d4ed8;">{{ number_format($sheq['man_hours']) }}</div>
                <div class="rpt-kpi-label">Man-Hours</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value">{{ $sheq['trir'] ?? '—' }}</div>
                <div class="rpt-kpi-label">TRIR (per 200k hrs)</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value">{{ $sheq['ltifr'] ?? '—' }}</div>
                <div class="rpt-kpi-label">LTIFR (per 1M hrs)</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#0f766e;">{{ $sheq['near_miss_ratio'] ?? '—' }}</div>
                <div class="rpt-kpi-label">Near-Miss Ratio</div>
            </div>
        </div>

        <div class="rpt-grid-4">
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ $sheq['overdue_capas'] > 0 ? '#dc2626' : '#16a34a' }};">{{ $sheq['overdue_capas'] }}</div>
                <div class="rpt-kpi-label">Overdue CAPAs ({{ $sheq['overdue_ncrs'] }} NCR / {{ $sheq['overdue_snags'] }} Snag)</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ $sheq['ptw_expired'] > 0 ? '#dc2626' : '#16a34a' }};">{{ $sheq['ptw_active'] }} / {{ $sheq['ptw_expired'] }}</div>
                <div class="rpt-kpi-label">Active / Expired Permits</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ ($sheq['risks']['critical'] + $sheq['risks']['high']) > 0 ? '#d97706' : '#16a34a' }};">{{ $sheq['risks']['critical'] }} / {{ $sheq['risks']['high'] }}</div>
                <div class="rpt-kpi-label">Critical / High Risks</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#1d4ed8;">{{ $sheq['toolbox']['total'] }}</div>
                <div class="rpt-kpi-label">Toolbox Talks ({{ $sheq['toolbox']['this_month'] }} this mo · {{ $sheq['toolbox']['attendees'] }} att.)</div>
            </div>
        </div>

        <div class="rpt-grid-2">
            <div class="rpt-card">
                <div class="rpt-card-title">Safety &amp; Permit Indicators</div>
                <table class="rpt-mini-table">
                    <tbody>
                        <tr><td style="font-weight:600;">Recordable Incidents</td><td style="font-weight:700;">{{ $sheq['recordable'] }}</td></tr>
                        <tr><td style="font-weight:600;">Lost-Time Injuries (LTI)</td><td style="font-weight:700;">{{ $sheq['lti'] }}</td></tr>
                        <tr><td style="font-weight:600;">Near Misses Reported</td><td style="font-weight:700;">{{ $sheq['near_miss'] }}</td></tr>
                        <tr><td style="font-weight:600;">Permits Expiring Within 24h</td><td style="font-weight:700;color:{{ $sheq['ptw_expiring'] > 0 ? '#d97706' : '#16a34a' }};">{{ $sheq['ptw_expiring'] }}</td></tr>
                        <tr><td style="font-weight:600;">Avg Inspection Score</td><td style="font-weight:700;">{{ $sheq['avg_inspection_score'] !== null ? $sheq['avg_inspection_score'].'%' : '—' }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Risk Register &amp; Engagement</div>
                <table class="rpt-mini-table">
                    <tbody>
                        <tr><td style="font-weight:600;">Total Open Risks</td><td style="font-weight:700;">{{ $sheq['risks']['total'] }}</td></tr>
                        <tr><td style="font-weight:600;">Critical Residual Risks</td><td style="font-weight:700;color:{{ $sheq['risks']['critical'] > 0 ? '#dc2626' : '#16a34a' }};">{{ $sheq['risks']['critical'] }}</td></tr>
                        <tr><td style="font-weight:600;">High Residual Risks</td><td style="font-weight:700;color:{{ $sheq['risks']['high'] > 0 ? '#d97706' : '#16a34a' }};">{{ $sheq['risks']['high'] }}</td></tr>
                        <tr><td style="font-weight:600;">Overdue Risk Reviews</td><td style="font-weight:700;">{{ $sheq['risks']['overdue'] }}</td></tr>
                        <tr><td style="font-weight:600;">Toolbox Talk Attendees</td><td style="font-weight:700;">{{ $sheq['toolbox']['attendees'] }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- FINANCIAL REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'financial' && $this->mayRead('financial'))
        @php $fin = $this->getFinancialReport(); @endphp
        <div class="rpt-grid-4">
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:var(--fi-accent, #1d4ed8);">
                    {{ \App\Support\CurrencyHelper::formatCompact($fin['invoiced']) }}</div>
                <div class="rpt-kpi-label">Invoiced</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#059669;">
                    {{ \App\Support\CurrencyHelper::formatCompact($fin['received']) }}</div>
                <div class="rpt-kpi-label">Received</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#ef4444;">
                    {{ \App\Support\CurrencyHelper::formatCompact($fin['expenses']) }}</div>
                <div class="rpt-kpi-label">Expenses</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#d97706;">
                    {{ \App\Support\CurrencyHelper::formatCompact($fin['outstanding']) }}</div>
                <div class="rpt-kpi-label">Outstanding ({{ $fin['overdue'] }} overdue)</div>
            </div>
        </div>

        {{-- Cash Flow Chart --}}
        <div class="rpt-card">
            <div class="rpt-card-title">Monthly Cash Flow</div>
            @php $maxCF = max(1, max(array_column($fin['cashFlow'], 'invoiced')), max(array_column($fin['cashFlow'], 'received')), max(array_column($fin['cashFlow'], 'expenses'))); @endphp
            <div style="display:flex;gap:6px;align-items:flex-end;height:100px;">
                @foreach($fin['cashFlow'] as $cf)
                    <div style="flex:1;display:flex;gap:2px;align-items:flex-end;">
                        <div style="flex:1;background:var(--fi-accent, #1d4ed8);border-radius:2px 2px 0 0;height:{{ max(2, ($cf['invoiced'] / $maxCF) * 80) }}px;"
                            title="Invoiced: {{ \App\Support\CurrencyHelper::format($cf['invoiced'], 0) }}"></div>
                        <div style="flex:1;background:#10b981;border-radius:2px 2px 0 0;height:{{ max(2, ($cf['received'] / $maxCF) * 80) }}px;"
                            title="Received: {{ \App\Support\CurrencyHelper::format($cf['received'], 0) }}"></div>
                        <div style="flex:1;background:#ef4444;border-radius:2px 2px 0 0;height:{{ max(2, ($cf['expenses'] / $maxCF) * 80) }}px;"
                            title="Expenses: {{ \App\Support\CurrencyHelper::format($cf['expenses'], 0) }}"></div>
                    </div>
                @endforeach
            </div>
            <div style="display:flex;gap:6px;margin-top:4px;">@foreach($fin['cashFlow'] as $cf)<div
            style="flex:1;text-align:center;font-size:9px;color:#94a3b8;">{{ $cf['label'] }}</div>@endforeach</div>
            <div style="display:flex;gap:16px;margin-top:8px;font-size:10px;">
                <span style="display:flex;align-items:center;gap:4px;"><span
                        style="width:8px;height:8px;border-radius:2px;background:var(--fi-accent, #1d4ed8);"></span> Invoiced</span>
                <span style="display:flex;align-items:center;gap:4px;"><span
                        style="width:8px;height:8px;border-radius:2px;background:#10b981;"></span> Received</span>
                <span style="display:flex;align-items:center;gap:4px;"><span
                        style="width:8px;height:8px;border-radius:2px;background:#ef4444;"></span> Expenses</span>
            </div>
        </div>

        {{-- Invoice Status + Expense Breakdown --}}
        <div class="rpt-grid-2">
            <div class="rpt-card">
                <div class="rpt-card-title">Invoices by Status</div>
                <table class="rpt-mini-table">
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Count</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($fin['byStatus'] as $s)
                            <tr>
                                <td><span class="rpt-badge"
                                        style="background:rgba(29, 78, 216, 0.08);color:var(--fi-accent, #1d4ed8);">{{ $s['status'] }}</span></td>
                                <td style="font-weight:700;">{{ $s['count'] }}</td>
                                <td style="font-weight:600;">{{ \App\Support\CurrencyHelper::format($s['total'], 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Expenses by Category</div>
                @php $maxExp = max(1, max(array_column($fin['expenseBreakdown'] ?: [['total' => 0]], 'total'))); @endphp
                @forelse($fin['expenseBreakdown'] as $eb)
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                        <span
                            style="width:100px;font-size:11px;font-weight:600;color:#6b7280;text-align:right;">{{ $eb['category'] }}</span>
                        <div class="rpt-bar-track" style="flex:1;">
                            <div class="rpt-bar-fill" style="width:{{ ($eb['total'] / $maxExp) * 100 }}%;background:#ef4444;">
                                {{ $eb['total_fmt'] }}</div>
                        </div>
                        <span style="font-size:10px;color:#94a3b8;">{{ $eb['count'] }}</span>
                    </div>
                @empty
                    <div style="text-align:center;padding:1rem;color:#9ca3af;font-size:12px;">No expenses</div>
                @endforelse
            </div>
        </div>
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- TASK REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'tasks')
        @php $tr = $this->getTaskReport(); @endphp
        <div class="rpt-grid-4">
            <div class="rpt-kpi">
                <div class="rpt-kpi-value">{{ $tr['createdInRange'] }}</div>
                <div class="rpt-kpi-label">Created in Period</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#10b981;">{{ $tr['completedInRange'] }}</div>
                <div class="rpt-kpi-label">Completed in Period</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#ef4444;">{{ count($tr['overdue']) }}</div>
                <div class="rpt-kpi-label">Overdue</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#3b82f6;">{{ $tr['byStatus']['in_progress'] ?? 0 }}</div>
                <div class="rpt-kpi-label">In Progress</div>
            </div>
        </div>
        <div class="rpt-grid-2">
            <div class="rpt-card">
                <div class="rpt-card-title">Tasks by Status</div>
                @php $statusColors = ['to_do' => '#94a3b8', 'in_progress' => '#3b82f6', 'review' => '#f59e0b', 'done' => '#10b981', 'blocked' => '#ef4444'];
                $totalT = max(1, array_sum($tr['byStatus'])); @endphp
                @foreach($tr['byStatus'] as $s => $c)
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:5px;">
                        <span
                            style="width:80px;font-size:11px;font-weight:600;color:#6b7280;text-align:right;">{{ ucfirst(str_replace('_', ' ', $s)) }}</span>
                        <div class="rpt-bar-track" style="flex:1;">
                            <div class="rpt-bar-fill"
                                style="width:{{ max(($c > 0 ? 8 : 0), round(($c / $totalT) * 100)) }}%;background:{{ $statusColors[$s] ?? '#6b7280' }};">
                            </div>
                        </div>
                        <span style="width:30px;font-size:12px;font-weight:700;text-align:center;">{{ $c }}</span>
                    </div>
                @endforeach
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Tasks by Assignee (Top 15)</div>
                <table class="rpt-mini-table">
                    <thead>
                        <tr>
                            <th>Assignee</th>
                            <th>Total</th>
                            <th>Done</th>
                            <th>%</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($tr['byAssignee'] as $name => $a)
                            @php $aPct = $a['total'] > 0 ? round(($a['done'] / $a['total']) * 100) : 0; @endphp
                            <tr>
                                <td style="font-weight:600;">{{ $name }}</td>
                                <td style="font-weight:700;">{{ $a['total'] }}</td>
                                <td style="color:#10b981;font-weight:600;">{{ $a['done'] }}</td>
                                <td>{{ $aPct }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if(!empty($tr['overdue']))
            <div class="rpt-card">
                <div class="rpt-card-title" style="color:#ef4444;">⚠ Overdue Tasks</div>
                <table class="rpt-mini-table">
                    <thead>
                        <tr>
                            <th>Task</th>
                            <th>Assignee</th>
                            <th>Due</th>
                            <th>Days Over</th>
                            <th>Priority</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($tr['overdue'] as $ot)
                            <tr>
                                <td style="font-weight:600;">{{ Str::limit($ot['title'], 40) }}</td>
                                <td>{{ $ot['assignee'] }}</td>
                                <td>{{ $ot['due'] }}</td>
                                <td style="color:#ef4444;font-weight:700;">{{ $ot['days_overdue'] }}d</td>
                                <td><span class="rpt-badge"
                                        style="background:{{ $ot['priority'] === 'high' || $ot['priority'] === 'urgent' ? '#fef2f2' : '#f1f5f9' }};color:{{ $ot['priority'] === 'high' || $ot['priority'] === 'urgent' ? '#dc2626' : '#64748b' }};">{{ $ot['priority'] }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- DOCUMENT REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'documents')
        @php $dr = $this->getDocumentReport(); @endphp
        <div class="rpt-grid-3">
            <div class="rpt-card">
                <div class="rpt-card-title">By Status</div>@foreach($dr['by_status'] as $s => $c)<div
                    style="display:flex;justify-content:space-between;padding:4px 0;font-size:12px;border-bottom:1px solid #f3f4f6;">
                    <span style="font-weight:600;">{{ ucfirst($s) }}</span><span style="font-weight:700;">{{ $c }}</span>
                </div>@endforeach
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">By Discipline</div>@foreach($dr['by_discipline'] as $d => $c)<div
                    style="display:flex;justify-content:space-between;padding:4px 0;font-size:12px;border-bottom:1px solid #f3f4f6;">
                    <span style="font-weight:600;">{{ $d ?: '—' }}</span><span style="font-weight:700;">{{ $c }}</span>
                </div>@endforeach
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">By Suitability</div>@foreach($dr['by_suitability'] as $s => $c)<div
                    style="display:flex;justify-content:space-between;padding:4px 0;font-size:12px;border-bottom:1px solid #f3f4f6;">
                    <span style="font-weight:600;">{{ $s ?: '—' }}</span><span style="font-weight:700;">{{ $c }}</span>
                </div>@endforeach
            </div>
        </div>
        <div class="rpt-card">
            <div class="rpt-card-title">Recent Uploads ({{ $dr['total'] }} in period)</div>
            <table class="rpt-mini-table">
                <thead>
                    <tr>
                        <th>Doc #</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Suitability</th>
                        <th>Rev</th>
                        <th>By</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($dr['recent_uploads'] as $d)
                        <tr>
                            <td style="font-family:monospace;font-size:11px;">{{ $d['doc_number'] }}</td>
                            <td style="font-weight:600;">{{ Str::limit($d['title'], 35) }}</td>
                            <td><span class="rpt-badge" style="background:rgba(29, 78, 216, 0.08);color:var(--fi-accent, #1d4ed8);">{{ $d['status'] }}</span>
                            </td>
                            <td>{{ $d['suitability'] ?? '—' }}</td>
                            <td>{{ $d['revision'] }}</td>
                            <td>{{ $d['uploaded_by'] }}</td>
                            <td style="font-size:11px;">{{ $d['date'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- CONTRACT REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'contracts' && $this->mayRead('contracts'))
        @php $cr = $this->getContractReport(); @endphp
        <div class="rpt-grid-4">
            <div class="rpt-kpi">
                <div class="rpt-kpi-value">{{ \App\Support\CurrencyHelper::formatCompact($cr['totalOriginal']) }}</div>
                <div class="rpt-kpi-label">Original Value</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ $cr['variance'] > 0 ? '#ef4444' : '#10b981' }};">
                    {{ \App\Support\CurrencyHelper::formatCompact($cr['totalRevised']) }}</div>
                <div class="rpt-kpi-label">Revised Value</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#059669;">
                    {{ \App\Support\CurrencyHelper::formatCompact($cr['totalPaid']) }}</div>
                <div class="rpt-kpi-label">Total Paid</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:{{ $cr['variance'] > 0 ? '#ef4444' : '#10b981' }};">
                    {{ ($cr['variance'] >= 0 ? '+' : '') . \App\Support\CurrencyHelper::formatCompact($cr['variance']) }}</div>
                <div class="rpt-kpi-label">Variance</div>
            </div>
        </div>
        <div class="rpt-card">
            <div class="rpt-card-title">Contract Details</div>
            <table class="rpt-mini-table">
                <thead>
                    <tr>
                        <th>Contract #</th>
                        <th>Title</th>
                        <th>Vendor</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Original</th>
                        <th>Revised</th>
                        <th>Paid</th>
                        <th>%</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($cr['details'] as $c)
                        <tr>
                            <td style="font-family:monospace;font-size:11px;font-weight:600;">{{ $c['number'] }}</td>
                            <td>{{ Str::limit($c['title'], 30) }}</td>
                            <td>{{ $c['vendor'] }}</td>
                            <td><span class="rpt-badge" style="background:#dbeafe;color:#2563eb;">{{ $c['type'] }}</span></td>
                            <td><span class="rpt-badge"
                                    style="background:{{ $c['status'] === 'active' ? '#dcfce7' : '#f1f5f9' }};color:{{ $c['status'] === 'active' ? '#16a34a' : '#64748b' }};">{{ $c['status'] }}</span>
                            </td>
                            <td>{{ $c['original'] }}</td>
                            <td>{{ $c['revised'] }}</td>
                            <td style="color:#059669;font-weight:600;">{{ $c['paid'] }}</td>
                            <td style="font-weight:700;">{{ $c['pct'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- SAFETY REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'safety')
        @php $sr = $this->getSafetyReport(); @endphp
        <div class="rpt-grid-3">
            <div class="rpt-card">
                <div class="rpt-card-title">By Severity</div>
                @php $sevColors = ['critical' => '#dc2626', 'fatal' => '#991b1b', 'high' => '#ea580c', 'medium' => '#d97706', 'low' => '#65a30d', 'minor' => '#10b981']; @endphp
                @foreach($sr['bySeverity'] as $s => $c)<div
                    style="display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid #f3f4f6;"><span
                        style="font-weight:600;font-size:12px;color:{{ $sevColors[$s] ?? '#6b7280' }};">{{ ucfirst($s) }}</span><span
                style="font-weight:700;font-size:12px;">{{ $c }}</span></div>@endforeach
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">By Status</div>@foreach($sr['byStatus'] as $s => $c)<div
                    style="display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid #f3f4f6;font-size:12px;">
                    <span style="font-weight:600;">{{ ucfirst($s) }}</span><span style="font-weight:700;">{{ $c }}</span>
                </div>@endforeach
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Monthly Trend</div>
                @php $maxSf = max(1, max(array_column($sr['trend'], 'count'))); @endphp
                <div style="display:flex;align-items:flex-end;gap:4px;height:60px;">@foreach($sr['trend'] as $t)<div
                    style="flex:1;display:flex;flex-direction:column;align-items:center;">
                    <div style="width:100%;background:#ef4444;border-radius:3px 3px 0 0;height:{{ max(2, ($t['count'] / $maxSf) * 50) }}px;"
                        title="{{ $t['count'] }}"></div>
                    <div style="font-size:8px;color:#94a3b8;margin-top:2px;">{{ $t['label'] }}</div>
                </div>@endforeach</div>
            </div>
        </div>
        @if(!empty($sr['details']))
            <div class="rpt-card">
                <div class="rpt-card-title">Incident Details</div>
                <table class="rpt-mini-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Type</th>
                            <th>Severity</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Location</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sr['details'] as $i)
                            <tr>
                                <td style="font-weight:600;">{{ Str::limit($i['title'], 35) }}</td>
                                <td>{{ $i['type'] }}</td>
                                <td style="color:{{ $sevColors[$i['severity']] ?? '#6b7280' }};font-weight:700;">
                                    {{ ucfirst($i['severity']) }}</td>
                                <td><span class="rpt-badge" style="background:#f1f5f9;color:#64748b;">{{ $i['status'] }}</span></td>
                                <td style="font-size:11px;">{{ $i['date'] }}</td>
                                <td>{{ $i['location'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- ════════════════════════════════════════════ --}}
    {{-- RFI REPORT --}}
    {{-- ════════════════════════════════════════════ --}}
    @if($this->activeReport === 'rfis')
        @php $rr = $this->getRfiReport(); @endphp
        <div class="rpt-grid-3">
            <div class="rpt-kpi">
                <div class="rpt-kpi-value">{{ $rr['total'] }}</div>
                <div class="rpt-kpi-label">Total RFIs</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#3b82f6;">{{ $rr['avg_response_days'] }}d</div>
                <div class="rpt-kpi-label">Avg Response Time</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-value" style="color:#f59e0b;">{{ $rr['by_status']['open'] ?? 0 }}</div>
                <div class="rpt-kpi-label">Open RFIs</div>
            </div>
        </div>
        <div class="rpt-card">
            <div class="rpt-card-title">RFI Details</div>
            <table class="rpt-mini-table">
                <thead>
                    <tr>
                        <th>RFI #</th>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Assignee</th>
                        <th>Created</th>
                        <th>Response (days)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rr['details'] as $rfi)
                        <tr>
                            <td style="font-family:monospace;font-size:11px;">{{ $rfi['number'] }}</td>
                            <td style="font-weight:600;">{{ Str::limit($rfi['subject'], 40) }}</td>
                            <td><span class="rpt-badge" style="background:rgba(29, 78, 216, 0.08);color:var(--fi-accent, #1d4ed8);">{{ $rfi['status'] }}</span>
                            </td>
                            <td>{{ $rfi['assignee'] }}</td>
                            <td style="font-size:11px;">{{ $rfi['date'] }}</td>
                            <td style="font-weight:700;">{{ $rfi['response_days'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif


    @if ($this->mayRead('ai'))
    {{-- ── AI Project Pulse ─────────────────────────────────────────────── --}}
    <div style="background:linear-gradient(135deg,#0f172a 0%,#1e1b4b 50%,#0f172a 100%);border-radius:12px;padding:1.25rem;margin-bottom:1rem;border:1px solid rgba(29, 78, 216, 0.3);position:relative;overflow:hidden;">
        {{-- Background glow --}}
        <div style="position:absolute;top:-30px;right:-30px;width:120px;height:120px;background:radial-gradient(circle,rgba(29, 78, 216, 0.4) 0%,transparent 70%);border-radius:50%;pointer-events:none;"></div>

        {{-- Header row --}}
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:8px;">
            <div style="display:flex;align-items:center;gap:8px;">
                <div style="width:32px;height:32px;background:rgba(29, 78, 216, 0.2);border:1px solid rgba(29, 78, 216, 0.4);border-radius:8px;display:flex;align-items:center;justify-content:center;">
                    <svg fill="none" viewBox="0 0 24 24" stroke="#a5b4fc" stroke-width="1.5" style="width:16px;height:16px;">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z" />
                    </svg>
                </div>
                <div>
                    <div style="font-size:13px;font-weight:700;color:#e2e8f0;letter-spacing:0.02em;">AI Project Pulse</div>
                    <div style="font-size:11px;color:var(--fi-accent, #1d4ed8);">Powered by Google Gemini · Live project intelligence</div>
                </div>
            </div>
            <button wire:click="generateAiPulse"
                wire:loading.attr="disabled"
                style="display:inline-flex;align-items:center;gap:6px;padding:7px 16px;background:linear-gradient(135deg,var(--fi-accent, #1d4ed8),#8b5cf6);color:white;border:none;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer;transition:opacity .2s;"
                wire:loading.class="opacity-50">
                <svg wire:loading.remove wire:target="generateAiPulse" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" style="width:14px;height:14px;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                </svg>
                <svg wire:loading wire:target="generateAiPulse" class="animate-spin" fill="none" viewBox="0 0 24 24" style="width:14px;height:14px;">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="white" stroke-width="4"></circle>
                    <path class="opacity-75" fill="white" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <span wire:loading.remove wire:target="generateAiPulse">Generate AI Pulse</span>
                <span wire:loading wire:target="generateAiPulse">Analysing…</span>
            </button>
        </div>

        {{-- AI Pulse output --}}
        @if($this->aiPulse)
            <div style="background:rgba(255,255,255,0.05);border:1px solid rgba(29, 78, 216, 0.2);border-radius:8px;padding:1rem;margin-bottom:1rem;color:#e2e8f0;font-size:13px;line-height:1.7;"><div class="ai-answer ai-answer-dark">{{ \App\Services\Ai\AnswerFormatter::html($this->aiPulse) }}</div></div>
        @elseif(!$this->aiPulseLoading)
            <div style="background:rgba(255,255,255,0.03);border:1px dashed rgba(29, 78, 216, 0.3);border-radius:8px;padding:1rem;text-align:center;margin-bottom:1rem;">
                <div style="color:#6b7280;font-size:12px;">Click "Generate AI Pulse" to get a live, plain-English analysis of this project's current status across all modules.</div>
            </div>
        @endif

        {{-- Divider --}}
        <div style="height:1px;background:rgba(255,255,255,0.06);margin-bottom:1rem;"></div>

        {{-- Conversational Q&A --}}
        <div style="font-size:11px;font-weight:700;color:var(--fi-accent, #1d4ed8);text-transform:uppercase;letter-spacing:0.06em;margin-bottom:8px;">Ask About This Project</div>
        <div style="display:flex;gap:8px;align-items:stretch;">
            <input
                wire:model="aiQuestion"
                wire:keydown.enter="askAi"
                type="text"
                placeholder="e.g. What are the biggest risks right now? How many tasks are overdue?"
                style="flex:1;padding:8px 12px;background:rgba(255,255,255,0.07);border:1px solid rgba(29, 78, 216, 0.3);border-radius:8px;color:#e2e8f0;font-size:12px;outline:none;"
            >
            <button wire:click="askAi"
                wire:loading.attr="disabled"
                wire:loading.class="opacity-50"
                style="padding:8px 16px;background:rgba(29, 78, 216, 0.2);border:1px solid rgba(29, 78, 216, 0.4);border-radius:8px;color:#a5b4fc;font-size:12px;font-weight:700;cursor:pointer;white-space:nowrap;transition:all .2s;">
                <span wire:loading.remove wire:target="askAi">Ask AI</span>
                <span wire:loading wire:target="askAi">…</span>
            </button>
        </div>

        @if($this->aiAnswer)
            <div style="background:rgba(255,255,255,0.05);border:1px solid rgba(29, 78, 216, 0.2);border-radius:8px;padding:0.875rem;margin-top:10px;color:#e2e8f0;font-size:13px;line-height:1.7;">
                <div style="font-size:10px;font-weight:700;color:var(--fi-accent, #1d4ed8);text-transform:uppercase;letter-spacing:0.06em;margin-bottom:6px;">AI Response</div>
                <div class="ai-answer ai-answer-dark">{{ \App\Services\Ai\AnswerFormatter::html($this->aiAnswer) }}</div>
            </div>
        @endif
    </div>
    @endif
</x-filament-panels::page>