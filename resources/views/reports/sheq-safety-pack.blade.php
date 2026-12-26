<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SHEQ Safety Pack — {{ $project?->name ?? 'Project' }}</title>
    @php
        $metrics = $metrics ?? [];
        $incidents = $incidents ?? collect();
        $permits = $permits ?? collect();
        $risks = $risks ?? collect();
        $ncrs = $ncrs ?? collect();
        $inspections = $inspections ?? collect();
        $talks = $talks ?? collect();
        $manHours = (float) ($metrics['man_hours'] ?? 0);
        $overdueCapas = (int) ($metrics['overdue_capas'] ?? 0);
        $ptwActive = (int) ($metrics['ptw_active'] ?? 0);
        $ptwExpired = (int) ($metrics['ptw_expired'] ?? 0);
        $avgInspectionScore = $metrics['avg_inspection_score'] ?? null;
    @endphp
    <style>
        @page {
            size: A4;
            margin: 12mm;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #0f172a;
            margin: 0;
            padding: 0;
            font-size: 12px;
            line-height: 1.45;
            background: #f1f5f9;
        }

        .no-print {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 12px 24px;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .no-print .toolbar-actions {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .btn {
            border: 0;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            font-size: 12px;
            line-height: 1.2;
        }

        .btn-primary {
            background: #1d4ed8;
            color: #ffffff;
        }

        .btn-secondary {
            background: #e2e8f0;
            color: #1e293b;
        }

        .report-container {
            max-width: 960px;
            margin: 24px auto;
            padding: 28px 32px;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
        }

        header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
        }

        h1 {
            margin: 0;
            font-size: 20px;
            letter-spacing: -0.02em;
        }

        h2 {
            margin: 22px 0 8px;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #334155;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
            break-after: avoid;
            page-break-after: avoid;
        }

        .meta {
            color: #64748b;
            font-size: 11px;
            text-align: right;
            flex-shrink: 0;
        }

        .kpis {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 16px;
        }

        .kpi {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 6px;
            text-align: center;
            min-width: 0;
        }

        .kpi .val {
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
            word-break: break-word;
        }

        .kpi .lbl {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            margin-top: 2px;
        }

        .kpi.warn .val {
            color: #dc2626;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 11px;
        }

        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-footer-group;
        }

        th,
        td {
            border: 1px solid #e2e8f0;
            padding: 6px 8px;
            text-align: left;
            vertical-align: top;
            word-break: break-word;
        }

        th {
            background: #f8fafc;
            font-weight: 700;
            color: #334155;
        }

        .badge {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 600;
            background: #f1f5f9;
            color: #334155;
            white-space: nowrap;
        }

        .badge.danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge.warn {
            background: #fef3c7;
            color: #92400e;
        }

        .badge.ok {
            background: #dcfce7;
            color: #166534;
        }

        .empty {
            color: #94a3b8;
            font-style: italic;
            margin: 4px 0 12px;
        }

        tr,
        .kpi,
        .summary-box,
        .totals,
        .signature-block,
        header {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        @media print {
            body {
                background: #ffffff;
                padding: 0;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .no-print {
                display: none !important;
            }

            .report-container {
                width: 100%;
                max-width: none;
                margin: 0;
                padding: 0;
                box-shadow: none;
                border-radius: 0;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div><strong>SHEQ Safety &amp; Quality Pack</strong> — ready to print or save as PDF.</div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn btn-secondary" onclick="window.close(); if (!window.closed) { window.history.back(); }">Close</button>
        </div>
    </div>

    <div class="report-container">
        <header>
            <div>
                <h1>{{ $project?->name ?? 'Project' }}</h1>
                <div style="color:#475569;margin-top:2px;">Safety, Health, Environment, Quality &amp; Social Pack</div>
            </div>
            <div class="meta">
                <div>Project code: {{ $project?->code ?: '—' }}</div>
                <div>Generated: {{ now()->format('j M Y, H:i') }}</div>
                <div>By: {{ $generatedBy ?? '—' }}</div>
            </div>
        </header>

        <div class="kpis">
            <div class="kpi"><div class="val">{{ number_format($manHours) }}</div><div class="lbl">Man-hours</div></div>
            <div class="kpi"><div class="val">{{ $metrics['trir'] ?? '—' }}</div><div class="lbl">TRIR (per 200k hrs)</div></div>
            <div class="kpi"><div class="val">{{ $metrics['ltifr'] ?? '—' }}</div><div class="lbl">LTIFR (per 1M hrs)</div></div>
            <div class="kpi {{ $overdueCapas > 0 ? 'warn' : '' }}"><div class="val">{{ $overdueCapas }}</div><div class="lbl">Overdue CAPAs</div></div>
            <div class="kpi {{ $ptwExpired > 0 ? 'warn' : '' }}"><div class="val">{{ $ptwActive }}</div><div class="lbl">Active Permits ({{ $ptwExpired }} exp.)</div></div>
            <div class="kpi"><div class="val">{{ $avgInspectionScore !== null ? $avgInspectionScore . '%' : '—' }}</div><div class="lbl">Avg Inspection Score</div></div>
        </div>

        <h2>1. Safety Incidents ({{ $incidents->count() }})</h2>
        @if($incidents->isEmpty())
            <p class="empty">No safety incidents recorded.</p>
        @else
            <table>
                <thead><tr><th>#</th><th>Title</th><th>Type</th><th>Severity</th><th>Status</th><th>Date</th><th>Reported By</th></tr></thead>
                <tbody>
                    @foreach($incidents as $r)
                        <tr>
                            <td>{{ $r->incident_number ?? '—' }}</td>
                            <td>{{ $r->title ?? '—' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', (string) ($r->type ?? '—'))) }}</td>
                            <td><span class="badge {{ in_array($r->severity, ['critical','fatal','major','high']) ? 'danger' : '' }}">{{ ucfirst((string) ($r->severity ?? '—')) }}</span></td>
                            <td>{{ ucfirst((string) ($r->status ?? '—')) }}</td>
                            <td>{{ $r->incident_date?->format('j M Y') ?? '—' }}</td>
                            <td>{{ $r->reporter?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>2. Permits to Work ({{ $permits->count() }})</h2>
        @if($permits->isEmpty())
            <p class="empty">No permits to work recorded.</p>
        @else
            <table>
                <thead><tr><th>Permit #</th><th>Activity</th><th>Type</th><th>Issuer</th><th>Receiver</th><th>Valid Until</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($permits as $p)
                        @php $expired = in_array($p->ptw_status, ['active','extended']) && $p->ptw_valid_until?->isPast(); @endphp
                        <tr>
                            <td>{{ $p->ptw_number ?: ($p->incident_number ?? '—') }}</td>
                            <td>{{ $p->title ?? '—' }}</td>
                            <td>{{ \App\Models\SafetyIncident::$ptwTypes[$p->ptw_type] ?? ucfirst(str_replace('_', ' ', (string) ($p->ptw_type ?? '—'))) }}</td>
                            <td>{{ $p->ptwIssuer?->name ?? '—' }}</td>
                            <td>{{ $p->ptwReceiver?->name ?? '—' }}</td>
                            <td>{{ $p->ptw_valid_until?->format('j M Y H:i') ?? '—' }}</td>
                            <td><span class="badge {{ $expired ? 'danger' : ($p->ptw_status === 'active' ? 'ok' : '') }}">{{ $expired ? 'EXPIRED' : ucfirst((string) ($p->ptw_status ?? '—')) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>3. Top Open Risks &amp; JSAs ({{ $risks->count() }})</h2>
        @if($risks->isEmpty())
            <p class="empty">No open risk assessments.</p>
        @else
            <table>
                <thead><tr><th>#</th><th>Title / Activity</th><th>Hazard</th><th>Inherent</th><th>Residual</th><th>Owner</th><th>Review Date</th></tr></thead>
                <tbody>
                    @foreach($risks as $r)
                        <tr>
                            <td>{{ $r->risk_number ?? '—' }}</td>
                            <td>{{ $r->title ?? '—' }}</td>
                            <td>{{ \Illuminate\Support\Str::limit((string) ($r->hazard ?? ''), 80) ?: '—' }}</td>
                            <td>{{ $r->risk_score ?? '—' }} ({{ ucfirst((string) ($r->risk_level ?? '—')) }})</td>
                            <td><span class="badge {{ in_array($r->residual_level, ['critical','high']) ? 'danger' : ($r->residual_level === 'medium' ? 'warn' : 'ok') }}">{{ $r->residual_score ?? '—' }} ({{ ucfirst((string) ($r->residual_level ?? '—')) }})</span></td>
                            <td>{{ $r->owner?->name ?? '—' }}</td>
                            <td>{{ $r->review_date?->format('j M Y') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>4. Non-Conformance Reports ({{ $ncrs->count() }})</h2>
        @if($ncrs->isEmpty())
            <p class="empty">No NCRs recorded.</p>
        @else
            <table>
                <thead><tr><th>#</th><th>Title</th><th>Severity</th><th>Status</th><th>Due Date</th><th>Assignee</th></tr></thead>
                <tbody>
                    @foreach($ncrs as $r)
                        <tr>
                            <td>{{ $r->ncr_number ?? '—' }}</td>
                            <td>{{ $r->title ?? '—' }}</td>
                            <td>{{ ucfirst((string) ($r->severity ?? '—')) }}</td>
                            <td>{{ \App\Models\Ncr::$statuses[$r->status] ?? ucfirst(str_replace('_', ' ', (string) ($r->status ?? '—'))) }}</td>
                            <td>{{ $r->due_date?->format('j M Y') ?? '—' }}</td>
                            <td>{{ $r->assignee?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>5. Inspections ({{ $inspections->count() }})</h2>
        @if($inspections->isEmpty())
            <p class="empty">No inspections recorded.</p>
        @else
            <table>
                <thead><tr><th>#</th><th>Title</th><th>Type</th><th>Status</th><th>Score</th><th>Date</th><th>Inspector</th></tr></thead>
                <tbody>
                    @foreach($inspections as $r)
                        <tr>
                            <td>{{ $r->inspection_number ?? '—' }}</td>
                            <td>{{ $r->title ?? '—' }}</td>
                            <td>{{ \App\Models\InspectionTemplate::$types[$r->type] ?? ucfirst(str_replace('_', ' ', (string) ($r->type ?? '—'))) }}</td>
                            <td>{{ ucfirst((string) ($r->status ?? '—')) }}</td>
                            <td>{{ $r->score !== null ? $r->score . '%' : '—' }}</td>
                            <td>{{ $r->scheduled_date?->format('j M Y') ?? '—' }}</td>
                            <td>{{ $r->inspector?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>6. Toolbox Talks &amp; Inductions ({{ $talks->count() }})</h2>
        @if($talks->isEmpty())
            <p class="empty">No toolbox talks recorded.</p>
        @else
            <table>
                <thead><tr><th>Title</th><th>Topic</th><th>Date</th><th>Presenter</th><th>Attendees</th></tr></thead>
                <tbody>
                    @foreach($talks as $t)
                        <tr>
                            <td>{{ $t->title ?? '—' }}</td>
                            <td>{{ \App\Models\ToolboxTalk::$topics[$t->topic] ?? ucfirst(str_replace('_', ' ', (string) ($t->topic ?? '—'))) }}</td>
                            <td>{{ $t->conducted_date?->format('j M Y') ?? '—' }}</td>
                            <td>{{ $t->presenter?->name ?? '—' }}</td>
                            <td>{{ $t->attendee_count ?? 0 }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</body>
</html>
