<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Commercial Report Pack — {{ $project->name }}</title>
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
            tr, .kpi, .signoff-grid, .signoff-box { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div><strong>Commercial &amp; Cost Control Pack</strong> — formatted for A4 print / PDF export.</div>
        <div class="no-print-actions">
            <button type="button" class="btn" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn-secondary" onclick="window.close()">Close</button>
        </div>
    </div>

    <header>
        <div>
            <div class="brand-eyebrow">Commercial &amp; Financial Pack</div>
            <h1>{{ $project->name }}</h1>
            <div class="subtitle">
                Period: {{ $from->format('j M Y') }} – {{ $to->format('j M Y') }}
                @if($project->client) · Client: {{ $project->client->name }} @endif
                @if($project->manager) · PM: {{ $project->manager->name }} @endif
            </div>
        </div>
        <div class="meta">
            <div><strong>Project Code:</strong> {{ $project->code ?: '—' }}</div>
            <div><strong>Currency:</strong> {{ $project->currency ?: ($project->company?->currency ?: 'USD') }}</div>
            <div><strong>Generated:</strong> {{ now()->format('j M Y, H:i') }}</div>
            <div><strong>Prepared by:</strong> {{ $generatedBy }}</div>
        </div>
    </header>

    <h2>1. Commercial &amp; Financial Overview</h2>
    <div class="kpis">
        @if($canSeeContracts)
            <div class="kpi">
                <div class="val">{{ \App\Support\CurrencyHelper::formatCompact($contractTotals['revised']) }}</div>
                <div class="lbl">Revised Contract Value</div>
            </div>
            <div class="kpi ok">
                <div class="val">{{ \App\Support\CurrencyHelper::formatCompact($financial['received']) }}</div>
                <div class="lbl">Payments Received (Period)</div>
            </div>
            <div class="kpi {{ $financial['overdue_invoices'] > 0 ? 'danger' : 'warn' }}">
                <div class="val">{{ \App\Support\CurrencyHelper::formatCompact($financial['outstanding']) }}</div>
                <div class="lbl">Outstanding ({{ $financial['overdue_invoices'] }} overdue)</div>
            </div>
        @endif
        @if($canSeeCosts)
            <div class="kpi">
                <div class="val">{{ \App\Support\CurrencyHelper::formatCompact($financial['expenses']) }}</div>
                <div class="lbl">Project Expenses (Period)</div>
            </div>
        @elseif($canSeeBoq)
            <div class="kpi">
                <div class="val">{{ \App\Support\CurrencyHelper::formatCompact($boqTotal) }}</div>
                <div class="lbl">Total BOQ Value ({{ $boqs->count() }})</div>
            </div>
        @endif
    </div>

    @if($canSeeCosts && $evm !== null)
        <h2>2. Earned Value Cost Control</h2>
        <table>
            <thead>
                <tr>
                    <th class="num">BAC</th>
                    <th class="num">PV</th>
                    <th class="num">EV</th>
                    <th class="num">AC</th>
                    <th class="num">CPI</th>
                    <th class="num">EAC</th>
                    <th class="num">VAC</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['bac'], 0) }}</td>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['pv'], 0) }}</td>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['ev'], 0) }}</td>
                    <td class="num">{{ \App\Support\CurrencyHelper::format($evm['ac'], 0) }}</td>
                    <td class="num"><strong>{{ $evm['cpi'] !== null ? number_format($evm['cpi'], 2) : '—' }}</strong></td>
                    <td class="num">{{ $evm['eac'] !== null ? \App\Support\CurrencyHelper::format($evm['eac'], 0) : '—' }}</td>
                    <td class="num">{{ $evm['vac'] !== null ? \App\Support\CurrencyHelper::format($evm['vac'], 0) : '—' }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    @if($canSeeContracts)
        <h2>3. Contracts Register ({{ $contracts->count() }})</h2>
        @if($contracts->isEmpty())
            <p class="empty">No contracts linked to this project.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Contract #</th>
                        <th>Title</th>
                        <th>Vendor</th>
                        <th>Status</th>
                        <th class="num">Original</th>
                        <th class="num">Revised</th>
                        <th class="num">Paid</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($contracts as $c)
                        <tr>
                            <td>{{ $c->contract_number ?: '—' }}</td>
                            <td><strong>{{ $c->title }}</strong></td>
                            <td>{{ $c->vendor?->name ?? '—' }}</td>
                            <td><span class="badge {{ $c->status === 'active' ? 'ok' : '' }}">{{ ucfirst((string) $c->status) }}</span></td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($c->original_value, 0) }}</td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($c->revised_value, 0) }}</td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($c->amount_paid, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>4. Variations &amp; Change Orders ({{ $changeOrders->count() }})</h2>
        @if($changeOrders->isEmpty())
            <p class="empty">No variations or change orders recorded.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>CO #</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th class="num">Time Ext. (Days)</th>
                        <th class="num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($changeOrders as $co)
                        <tr>
                            <td>{{ $co->co_number ?: '—' }}</td>
                            <td>{{ $co->title }}</td>
                            <td><span class="badge {{ in_array($co->status, ['approved', 'implemented']) ? 'ok' : 'warn' }}">{{ ucfirst(str_replace('_', ' ', (string) $co->status)) }}</span></td>
                            <td class="num">{{ $co->time_extension_days ?? 0 }}</td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($co->amount, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if($canSeeBoq)
        <h2>5. Bill of Quantities Summary ({{ $boqs->count() }})</h2>
        @if($boqs->isEmpty())
            <p class="empty">No Bills of Quantities recorded.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>BOQ #</th>
                        <th>Name</th>
                        <th>Status</th>
                        <th class="num">Line Items</th>
                        <th class="num">Total Value</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($boqs as $boq)
                        <tr>
                            <td>{{ $boq->boq_number ?: '—' }}</td>
                            <td><strong>{{ $boq->name }}</strong></td>
                            <td><span class="badge brand">{{ ucfirst((string) $boq->status) }}</span></td>
                            <td class="num">{{ $boq->items_count }}</td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($boq->total_value, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if($canSeeContracts)
        <h2>6. Invoices in Period ({{ $invoices->count() }})</h2>
        @if($invoices->isEmpty())
            <p class="empty">No invoices issued during this reporting period.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Client</th>
                        <th>Issue Date</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th class="num">Total</th>
                        <th class="num">Paid</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoices as $inv)
                        <tr>
                            <td>{{ $inv->invoice_number ?: '—' }}</td>
                            <td>{{ $inv->client?->name ?? '—' }}</td>
                            <td>{{ $inv->issue_date?->format('j M Y') ?? '—' }}</td>
                            <td>{{ $inv->due_date?->format('j M Y') ?? '—' }}</td>
                            <td><span class="badge {{ $inv->status === 'paid' ? 'ok' : ($inv->status === 'overdue' ? 'danger' : 'brand') }}">{{ ucfirst((string) $inv->status) }}</span></td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($inv->total_amount, 0) }}</td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($inv->amount_paid, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if($canSeeCosts)
        <h2>7. Expense Breakdown by Category</h2>
        @if($expenseBreakdown->isEmpty())
            <p class="empty">No expenses recorded during this reporting period.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Category</th>
                        <th class="num">Entries</th>
                        <th class="num">Total Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($expenseBreakdown as $row)
                        <tr>
                            <td><strong>{{ ucfirst(str_replace('_', ' ', (string) $row->category)) }}</strong></td>
                            <td class="num">{{ $row->cnt }}</td>
                            <td class="num">{{ \App\Support\CurrencyHelper::format($row->total, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    <div class="signoff-grid">
        <div class="signoff-box">
            <div class="signoff-role">Quantity Surveyor / Commercial</div>
            <div class="signoff-name">{{ $generatedBy }}</div>
            <div class="signoff-line"></div>
            <div class="signoff-meta"><span>Signature</span><span>Date: {{ now()->format('j M Y') }}</span></div>
        </div>
        <div class="signoff-box">
            <div class="signoff-role">Project Manager Verification</div>
            <div class="signoff-name">{{ $project->manager?->name ?? '________________________' }}</div>
            <div class="signoff-line"></div>
            <div class="signoff-meta"><span>Signature</span><span>Date: ____________</span></div>
        </div>
        <div class="signoff-box">
            <div class="signoff-role">Finance / Director Approval</div>
            <div class="signoff-name">________________________</div>
            <div class="signoff-line"></div>
            <div class="signoff-meta"><span>Signature</span><span>Date: ____________</span></div>
        </div>
    </div>
</body>
</html>
