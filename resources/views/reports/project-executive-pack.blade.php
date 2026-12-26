<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Executive Project Pack — {{ $project->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #0f172a;
            margin: 0;
            padding: 28px;
            font-size: 12px;
            line-height: 1.45;
            background: #fff;
        }
        .no-print {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding: 12px 16px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }
        .no-print-actions { display: flex; gap: 8px; }
        .btn {
            background: #1d4ed8;
            color: #fff;
            border: 0;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            font-size: 12px;
        }
        .btn-secondary {
            background: #fff;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 8px 14px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            font-size: 12px;
        }
        header {
            border-bottom: 3px solid #1d4ed8;
            padding-bottom: 12px;
            margin-bottom: 18px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
        }
        .brand-eyebrow {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #1d4ed8;
            margin-bottom: 4px;
        }
        h1 { margin: 0; font-size: 20px; letter-spacing: -0.02em; color: #0f172a; }
        .subtitle { color: #475569; margin-top: 3px; font-size: 12px; }
        h2 {
            margin: 20px 0 8px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #1d4ed8;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
        }
        .meta { color: #475569; font-size: 11px; text-align: right; line-height: 1.5; }
        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 14px; }
        .kpis-6 { grid-template-columns: repeat(6, 1fr); }
        .kpi {
            border: 1px solid #e2e8f0;
            border-top: 3px solid #1d4ed8;
            border-radius: 6px;
            padding: 9px 10px;
            text-align: center;
            break-inside: avoid;
        }
        .kpi .val { font-size: 16px; font-weight: 800; color: #0f172a; }
        .kpi .lbl { font-size: 9px; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-top: 3px; }
        .kpi.ok { border-top-color: #16a34a; }
        .kpi.ok .val { color: #15803d; }
        .kpi.warn { border-top-color: #d97706; }
        .kpi.warn .val { color: #b45309; }
        .kpi.danger { border-top-color: #dc2626; }
        .kpi.danger .val { color: #dc2626; }
        .health-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 14px; }
        .health-card {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 8px 10px;
            break-inside: avoid;
        }
        .health-card.green { background: #f0fdf4; border-color: #bbf7d0; }
        .health-card.amber { background: #fffbeb; border-color: #fde68a; }
        .health-card.red { background: #fef2f2; border-color: #fecaca; }
        .health-title { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; }
        .health-card.green .health-title { color: #15803d; }
        .health-card.amber .health-title { color: #b45309; }
        .health-card.red .health-title { color: #b91c1c; }
        .health-detail { font-size: 11px; color: #334155; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 11px; }
        thead { display: table-header-group; }
        th, td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f8fafc; font-weight: 700; color: #334155; }
        tr { break-inside: avoid; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .badge {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 600;
            background: #f1f5f9;
            color: #334155;
        }
        .badge.brand { background: #dbeafe; color: #1d4ed8; }
        .badge.danger { background: #fee2e2; color: #991b1b; }
        .badge.warn { background: #fef3c7; color: #92400e; }
        .badge.ok { background: #dcfce7; color: #166534; }
        .empty { color: #94a3b8; font-style: italic; margin: 4px 0 12px; }
        .signoff-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-top: 26px;
            padding-top: 14px;
            border-top: 2px solid #e2e8f0;
            break-inside: avoid;
        }
        .signoff-box {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
            break-inside: avoid;
        }
        .signoff-role { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #1d4ed8; }
        .signoff-name { font-size: 11px; color: #334155; margin-top: 4px; min-height: 16px; }
        .signoff-line { border-bottom: 1px solid #94a3b8; height: 28px; margin-bottom: 4px; }
        .signoff-meta { font-size: 10px; color: #64748b; display: flex; justify-content: space-between; }
        @page { size: A4; margin: 12mm; }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
            thead { display: table-header-group; }
            tr, .kpi, .health-card, .signoff-grid, .signoff-box { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div><strong>Executive Project Report Pack</strong> — formatted for A4 print / PDF export.</div>
        <div class="no-print-actions">
            <button type="button" class="btn" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn-secondary" onclick="window.close()">Close</button>
        </div>
    </div>

    <header>
        <div>
            <div class="brand-eyebrow">Executive Status Pack</div>
            <h1>{{ $project->name }}</h1>
            <div class="subtitle">
                Period: {{ $from->format('j M Y') }} – {{ $to->format('j M Y') }}
                @if($project->client) · Client: {{ $project->client->name }} @endif
                @if($project->manager) · PM: {{ $project->manager->name }} @endif
            </div>
        </div>
        <div class="meta">
            <div><strong>Project Code:</strong> {{ $project->code ?: '—' }}</div>
            <div><strong>Status:</strong> {{ ucfirst(str_replace('_', ' ', (string) ($project->status ?: 'active'))) }}</div>
            <div><strong>Generated:</strong> {{ now()->format('j M Y, H:i') }}</div>
            <div><strong>Prepared by:</strong> {{ $generatedBy }}</div>
        </div>
    </header>

    <h2>1. Project Health &amp; Delivery Summary</h2>
    <div class="health-grid">
        @foreach($health as $item)
            <div class="health-card {{ $item['status'] }}">
                <div class="health-title">{{ $item['dimension'] }}</div>
                <div class="health-detail">{{ $item['detail'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="kpis">
        <div class="kpi {{ $taskSummary['completion_pct'] >= 75 ? 'ok' : '' }}">
            <div class="val">{{ $taskSummary['completion_pct'] }}%</div>
            <div class="lbl">Task Completion ({{ $taskSummary['done'] }}/{{ $taskSummary['total'] }})</div>
        </div>
        <div class="kpi {{ $taskSummary['overdue'] > 0 ? 'danger' : 'ok' }}">
            <div class="val">{{ $taskSummary['overdue'] }}</div>
            <div class="lbl">Overdue Tasks</div>
        </div>
        <div class="kpi">
            <div class="val">{{ $docStats['approved'] }}/{{ $docStats['total'] }}</div>
            <div class="lbl">Approved Documents ({{ $docStats['wip'] }} WIP)</div>
        </div>
        <div class="kpi {{ $openRfis->count() > 5 ? 'warn' : '' }}">
            <div class="val">{{ $openRfis->count() }}</div>
            <div class="lbl">Open RFIs</div>
        </div>
    </div>

    <h2>2. Earned Value Management (EVM) &amp; Schedule Performance</h2>
    @php
        $spiClass = $evm['spi'] === null ? '' : ($evm['spi'] >= 0.95 ? 'ok' : ($evm['spi'] >= 0.85 ? 'warn' : 'danger'));
        $cpiClass = $evm['cpi'] === null ? '' : ($evm['cpi'] >= 0.95 ? 'ok' : ($evm['cpi'] >= 0.85 ? 'warn' : 'danger'));
        $healthBadge = match($evm['health']) { 'critical' => 'danger', 'at_risk' => 'warn', default => 'ok' };
    @endphp
    <div style="margin-bottom:8px;font-size:11px;color:#475569;">
        Schedule Health: <span class="badge {{ $healthBadge }}">{{ $evm['health_label'] }}</span>
        · As of {{ $evm['as_of'] }}
        · Slipping Milestones: <strong>{{ $evm['slipping_milestones'] }}</strong>
        · Critical Tasks: <strong>{{ $evm['critical_tasks'] }}</strong>
    </div>

    <div class="kpis {{ $canSeeCosts ? 'kpis-6' : '' }}">
        <div class="kpi">
            <div class="val">{{ number_format($evm['planned_percent'], 1) }}%</div>
            <div class="lbl">Planned Progress</div>
        </div>
        <div class="kpi {{ $evm['earned_percent'] >= $evm['planned_percent'] ? 'ok' : 'warn' }}">
            <div class="val">{{ number_format($evm['earned_percent'], 1) }}%</div>
            <div class="lbl">Earned Progress</div>
        </div>
        <div class="kpi {{ $spiClass }}">
            <div class="val">{{ $evm['spi'] !== null ? number_format($evm['spi'], 2) : '—' }}</div>
            <div class="lbl">SPI (Schedule Index)</div>
        </div>
        <div class="kpi {{ $evm['slipping_milestones'] > 0 ? 'danger' : 'ok' }}">
            <div class="val">{{ $evm['slipping_milestones'] }}</div>
            <div class="lbl">Slipping Milestones</div>
        </div>
        @if($canSeeCosts)
            <div class="kpi {{ $cpiClass }}">
                <div class="val">{{ $evm['cpi'] !== null ? number_format($evm['cpi'], 2) : '—' }}</div>
                <div class="lbl">CPI (Cost Index)</div>
            </div>
            <div class="kpi {{ ($evm['vac'] ?? 0) < 0 ? 'danger' : 'ok' }}">
                <div class="val">{{ $evm['vac'] !== null ? \App\Support\CurrencyHelper::formatCompact($evm['vac']) : '—' }}</div>
                <div class="lbl">VAC (Variance at Comp.)</div>
            </div>
        @endif
    </div>

    @if($canSeeCosts)
        <table>
            <thead>
                <tr>
                    <th>BAC (Budget)</th>
                    <th>PV (Planned Value)</th>
                    <th>EV (Earned Value)</th>
                    <th>AC (Actual Cost)</th>
                    <th>EAC (Est. at Comp.)</th>
                    <th>VAC (Variance)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['bac'], 0) }}</td>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['pv'], 0) }}</td>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['ev'], 0) }}</td>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['ac'], 0) }}</td>
                    <td class="num">{{ $evm['eac'] !== null ? \App\Support\CurrencyHelper::format($evm['eac'], 0) : '—' }}</td>
                    <td class="num">{{ $evm['vac'] !== null ? \App\Support\CurrencyHelper::format($evm['vac'], 0) : '—' }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <h2>3. Key Milestones ({{ $milestones->count() }})</h2>
    @if($milestones->isEmpty())
        <p class="empty">No milestones defined for this project.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Milestone</th>
                    <th>Target Date</th>
                    <th>Actual Date</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($milestones as $ms)
                    @php
                        $isLate = $ms->status !== 'completed' && $ms->target_date && $ms->target_date->isPast();
                        $msBadge = match($ms->status) { 'completed' => 'ok', 'delayed' => 'danger', 'in_progress' => 'brand', default => ($isLate ? 'danger' : '') };
                    @endphp
                    <tr>
                        <td><strong>{{ $ms->name }}</strong></td>
                        <td>{{ $ms->target_date?->format('j M Y') ?? '—' }}</td>
                        <td>{{ $ms->actual_date?->format('j M Y') ?? '—' }}</td>
                        <td>
                            <span class="badge {{ $msBadge }}">{{ ucfirst(str_replace('_', ' ', (string) $ms->status)) }}</span>
                            @if($isLate)<span class="badge danger">Late</span>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>4. Overdue Tasks ({{ $overdueTasks->count() }})</h2>
    @if($overdueTasks->isEmpty())
        <p class="empty">No overdue tasks.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Task</th>
                    <th>Assignee</th>
                    <th>Priority</th>
                    <th>Due Date</th>
                    <th class="num">Days Overdue</th>
                </tr>
            </thead>
            <tbody>
                @foreach($overdueTasks as $task)
                    <tr>
                        <td>{{ $task->title }}</td>
                        <td>{{ $task->assignee?->name ?? 'Unassigned' }}</td>
                        <td><span class="badge {{ in_array($task->priority, ['high', 'urgent']) ? 'danger' : '' }}">{{ ucfirst((string) ($task->priority ?? 'medium')) }}</span></td>
                        <td>{{ $task->due_date?->format('j M Y') ?? '—' }}</td>
                        <td class="num">{{ $task->due_date ? (int) $task->due_date->diffInDays(now()) : 0 }}d</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>5. Open RFIs ({{ $openRfis->count() }})</h2>
    @if($openRfis->isEmpty())
        <p class="empty">No open RFIs.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>RFI #</th>
                    <th>Subject</th>
                    <th>Assignee</th>
                    <th>Status</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
                @foreach($openRfis as $rfi)
                    <tr>
                        <td>{{ $rfi->rfi_number ?: '—' }}</td>
                        <td>{{ $rfi->subject }}</td>
                        <td>{{ $rfi->assignee?->name ?? '—' }}</td>
                        <td><span class="badge brand">{{ ucfirst(str_replace('_', ' ', (string) $rfi->status)) }}</span></td>
                        <td>{{ $rfi->created_at?->format('j M Y') ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($sheq !== null)
        <h2>6. SHEQ Compliance Snapshot</h2>
        <div class="kpis kpis-6">
            <div class="kpi"><div class="val">{{ number_format($sheq['man_hours']) }}</div><div class="lbl">Man-hours</div></div>
            <div class="kpi"><div class="val">{{ $sheq['trir'] ?? '—' }}</div><div class="lbl">TRIR</div></div>
            <div class="kpi"><div class="val">{{ $sheq['ltifr'] ?? '—' }}</div><div class="lbl">LTIFR</div></div>
            <div class="kpi {{ $sheq['overdue_capas'] > 0 ? 'danger' : 'ok' }}"><div class="val">{{ $sheq['overdue_capas'] }}</div><div class="lbl">Overdue CAPAs</div></div>
            <div class="kpi {{ $sheq['ptw_expired'] > 0 ? 'danger' : '' }}"><div class="val">{{ $sheq['ptw_active'] }}</div><div class="lbl">Active Permits ({{ $sheq['ptw_expired'] }} exp.)</div></div>
            <div class="kpi {{ ($sheq['risks']['critical'] + $sheq['risks']['high']) > 0 ? 'warn' : 'ok' }}"><div class="val">{{ $sheq['risks']['critical'] }}/{{ $sheq['risks']['high'] }}</div><div class="lbl">Critical / High Risks</div></div>
        </div>
    @endif

    <div class="signoff-grid">
        <div class="signoff-box">
            <div class="signoff-role">Prepared By</div>
            <div class="signoff-name">{{ $generatedBy }}</div>
            <div class="signoff-line"></div>
            <div class="signoff-meta"><span>Signature</span><span>Date: {{ now()->format('j M Y') }}</span></div>
        </div>
        <div class="signoff-box">
            <div class="signoff-role">Project Manager Review</div>
            <div class="signoff-name">{{ $project->manager?->name ?? '________________________' }}</div>
            <div class="signoff-line"></div>
            <div class="signoff-meta"><span>Signature</span><span>Date: ____________</span></div>
        </div>
        <div class="signoff-box">
            <div class="signoff-role">Client / Executive Approval</div>
            <div class="signoff-name">{{ $project->client?->name ?? '________________________' }}</div>
            <div class="signoff-line"></div>
            <div class="signoff-meta"><span>Signature</span><span>Date: ____________</span></div>
        </div>
    </div>
</body>
</html>
