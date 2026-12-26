<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quotation {{ $quotation->quotation_number ?? '' }}</title>
    @php
        $brandColor = $company?->primary_color ?: '#1d4ed8';
        $companyName = $company?->name ?: config('app.name');
        $logoUrl = $company?->getLogoUrl();
        $fmt = fn ($val) => \App\Support\CurrencyHelper::format($val !== null && $val !== '' ? (float) $val : null);
        $statusKey = (string) ($quotation->status ?? 'draft');
        $statusLabel = \App\Models\Quotation::$statuses[$statusKey] ?? ucfirst(str_replace('_', ' ', $statusKey));
        $isExpired = method_exists($quotation, 'isExpired') ? $quotation->isExpired() : false;
        $daysRemaining = $quotation->valid_until
            ? (int) max(0, now()->startOfDay()->diffInDays($quotation->valid_until->copy()->startOfDay(), false))
            : null;
        $items = $quotation->items ?? collect();
        $footerMeta = implode(' · ', array_filter([$companyName, $company?->phone, $company?->email]));
    @endphp
    <style>
        @page {
            size: A4;
            margin: 12mm;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html,
        body {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Tahoma, Geneva, Verdana, sans-serif;
            color: #1f2937;
            font-size: 13px;
            line-height: 1.55;
            background: #f1f5f9;
        }

        /* ── Toolbar ── */
        .no-print {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            background: #ffffff;
            padding: 12px 24px;
            border-bottom: 1px solid #e2e8f0;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .no-print .toolbar-title {
            font-size: 13px;
            color: #475569;
        }

        .no-print .toolbar-actions {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .btn {
            border: 0;
            padding: 8px 18px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            font-size: 13px;
            line-height: 1.2;
        }

        .btn-primary {
            background: {{ $brandColor }};
            color: #ffffff;
        }

        .btn-secondary {
            background: #e2e8f0;
            color: #1e293b;
        }

        .quote-container {
            max-width: 820px;
            margin: 24px auto;
            padding: 36px;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
        }

        /* ── Header ── */
        header.quote-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 32px;
            border-bottom: 3px solid {{ $brandColor }};
            padding-bottom: 20px;
        }

        .company-info h1 {
            font-size: 22px;
            color: {{ $brandColor }};
            margin-bottom: 4px;
        }

        .company-info p {
            color: #6b7280;
            font-size: 12px;
        }

        .quote-badge {
            text-align: right;
            flex-shrink: 0;
        }

        .quote-badge h2 {
            font-size: 28px;
            font-weight: 800;
            color: {{ $brandColor }};
            letter-spacing: 2px;
            text-transform: uppercase;
            line-height: 1.1;
        }

        .quote-badge .quote-number {
            font-size: 15px;
            color: #6b7280;
            margin-top: 4px;
            font-weight: 600;
        }

        /* ── Status ── */
        .status-badge {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 20px;
            font-weight: 700;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-top: 8px;
        }

        .status-draft {
            background: #f3f4f6;
            color: #6b7280;
        }

        .status-sent {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-viewed {
            background: #e0f2fe;
            color: #0369a1;
        }

        .status-accepted {
            background: #d1fae5;
            color: #059669;
        }

        .status-rejected {
            background: #fee2e2;
            color: #dc2626;
        }

        .status-expired {
            background: #fef3c7;
            color: #d97706;
        }

        .status-invoiced {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-cancelled {
            background: #f3f4f6;
            color: #9ca3af;
        }

        /* ── Meta Grid ── */
        .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 28px;
        }

        .meta-box {
            background: #f9fafb;
            border-radius: 8px;
            padding: 16px 18px;
            border: 1px solid #e5e7eb;
        }

        .meta-box h3 {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #6b7280;
            margin-bottom: 8px;
            font-weight: 700;
        }

        .meta-box p {
            font-size: 13px;
            margin-bottom: 2px;
            word-break: break-word;
        }

        .meta-box .name {
            font-weight: 700;
            font-size: 15px;
            color: #111827;
        }

        /* ── Dates row ── */
        .dates-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 24px;
        }

        .date-item .label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #6b7280;
            font-weight: 700;
        }

        .date-item .value {
            font-size: 14px;
            font-weight: 600;
            color: #111827;
        }

        /* ── Items Table ── */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }

        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-footer-group;
        }

        .items-table thead th {
            background: {{ $brandColor }};
            color: #ffffff;
            padding: 10px 14px;
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            font-weight: 700;
        }

        .items-table thead th:first-child {
            border-radius: 6px 0 0 0;
        }

        .items-table thead th:last-child {
            border-radius: 0 6px 0 0;
            text-align: right;
        }

        .items-table thead th.right {
            text-align: right;
        }

        .items-table thead th.center {
            text-align: center;
        }

        .items-table tbody td {
            padding: 10px 14px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
            word-break: break-word;
        }

        .items-table tbody tr:hover {
            background: #f9fafb;
        }

        .items-table tbody td.right {
            text-align: right;
            white-space: nowrap;
        }

        .items-table tbody td.center {
            text-align: center;
            white-space: nowrap;
        }

        .items-table tbody td.desc {
            font-weight: 500;
        }

        /* ── Summary ── */
        .summary-grid {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 28px;
        }

        .summary-box {
            width: 100%;
            max-width: 300px;
        }

        .summary-line {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 7px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13px;
        }

        .summary-line.total {
            border-top: 2px solid {{ $brandColor }};
            border-bottom: none;
            font-size: 17px;
            font-weight: 800;
            color: {{ $brandColor }};
            padding: 10px 0;
        }

        /* ── Validity Banner ── */
        .validity-banner {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 8px;
            padding: 12px 16px;
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .validity-banner .text {
            color: #1e40af;
            font-size: 13px;
            font-weight: 500;
        }

        .validity-banner.expired {
            background: #fef2f2;
            border-color: #fecaca;
        }

        .validity-banner.expired .text {
            color: #dc2626;
        }

        /* ── Notes ── */
        .notes-section {
            background: #f9fafb;
            border-radius: 8px;
            padding: 16px 18px;
            margin-bottom: 20px;
            border: 1px solid #e5e7eb;
        }

        .notes-section h3 {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #6b7280;
            margin-bottom: 8px;
            font-weight: 700;
        }

        .notes-section p {
            color: #374151;
            font-size: 12px;
            white-space: pre-line;
            word-break: break-word;
        }

        /* ── Footer ── */
        .quote-footer {
            border-top: 1px solid #e5e7eb;
            padding-top: 16px;
            text-align: center;
            color: #6b7280;
            font-size: 11px;
        }

        .quote-footer p {
            margin-bottom: 4px;
        }

        /* ── Pagination Hygiene ── */
        tr,
        .kpi,
        .summary-box,
        .totals,
        .signature-block,
        header,
        .meta-box,
        .dates-row,
        .validity-banner,
        .notes-section,
        .quote-footer {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        h2,
        h3 {
            break-after: avoid;
            page-break-after: avoid;
        }

        /* ── Print ── */
        @media print {
            body {
                background: #ffffff;
                font-size: 12px;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .no-print {
                display: none !important;
            }

            .quote-container {
                width: 100%;
                max-width: none;
                padding: 0;
                margin: 0;
                box-shadow: none;
                border-radius: 0;
            }

            .items-table tbody tr:hover {
                background: transparent;
            }
        }
    </style>
</head>

<body>
    <div class="no-print">
        <div class="toolbar-title">
            <strong>Quotation {{ $quotation->quotation_number ? '#' . $quotation->quotation_number : '' }}</strong> — ready to print or save as PDF.
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn btn-secondary" onclick="window.close(); if (!window.closed) { window.history.back(); }">Close</button>
        </div>
    </div>

    <div class="quote-container">
        {{-- Header --}}
        <header class="quote-header">
            <div class="company-info">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $companyName }}"
                        style="max-height:48px;max-width:200px;margin-bottom:8px;display:block;">
                @endif
                <h1>{{ $companyName }}</h1>
                @if($company?->address)
                    <p>{{ $company->address }}</p>
                @endif
                @if($company?->email)
                    <p>{{ $company->email }}</p>
                @endif
                @if($company?->phone)
                    <p>{{ $company->phone }}</p>
                @endif
            </div>
            <div class="quote-badge">
                <h2>Quotation</h2>
                <div class="quote-number"># {{ $quotation->quotation_number ?? '—' }}</div>
                <span class="status-badge status-{{ $statusKey }}">{{ $statusLabel }}</span>
            </div>
        </header>

        {{-- Client + Project Meta --}}
        <div class="meta-grid">
            <div class="meta-box">
                <h3>Prepared For</h3>
                @if($quotation->client)
                    <p class="name">{{ $quotation->client->name ?? '—' }}</p>
                    @if($quotation->client->company_name)
                        <p>{{ $quotation->client->company_name }}</p>
                    @endif
                    @if($quotation->client->email)
                        <p>{{ $quotation->client->email }}</p>
                    @endif
                    @if($quotation->client->phone)
                        <p>{{ $quotation->client->phone }}</p>
                    @endif
                    @if($quotation->client->address)
                        <p>{{ $quotation->client->address }}</p>
                    @endif
                @else
                    <p class="name">—</p>
                @endif
            </div>
            <div class="meta-box">
                <h3>Project Details</h3>
                @if($quotation->project)
                    <p class="name">{{ $quotation->project->name ?? '—' }}</p>
                    @if($quotation->project->code)
                        <p>Code: {{ $quotation->project->code }}</p>
                    @endif
                @endif
                @if($quotation->reference)
                    <p>Ref: {{ $quotation->reference }}</p>
                @endif
                @if($quotation->title)
                    <p style="margin-top:6px;font-weight:600;">{{ $quotation->title }}</p>
                @endif
                @if(!$quotation->project && !$quotation->reference && !$quotation->title)
                    <p class="name">—</p>
                @endif
            </div>
        </div>

        {{-- Dates --}}
        <div class="dates-row">
            <div class="date-item">
                <div class="label">Issue Date</div>
                <div class="value">{{ $quotation->issue_date?->format('M d, Y') ?? '—' }}</div>
            </div>
            <div class="date-item">
                <div class="label">Valid Until</div>
                <div class="value" style="{{ $isExpired ? 'color:#dc2626;' : '' }}">
                    {{ $quotation->valid_until?->format('M d, Y') ?? '—' }}
                    @if($isExpired)
                        <span style="font-size:11px;color:#dc2626;"> (EXPIRED)</span>
                    @endif
                </div>
            </div>
            <div class="date-item">
                <div class="label">Prepared By</div>
                <div class="value">{{ $quotation->creator?->name ?? '—' }}</div>
            </div>
        </div>

        {{-- Validity Banner --}}
        @if($quotation->valid_until)
            <div class="validity-banner {{ $isExpired ? 'expired' : '' }}">
                <span class="text">
                    @if($isExpired)
                        This quotation expired on {{ $quotation->valid_until->format('M d, Y') }}.
                    @elseif($statusKey === 'accepted')
                        This quotation was accepted{{ $quotation->accepted_at ? ' on ' . $quotation->accepted_at->format('M d, Y') : '' }}.
                    @else
                        This quotation is valid until {{ $quotation->valid_until->format('M d, Y') }}
                        ({{ $daysRemaining }} {{ $daysRemaining === 1 ? 'day' : 'days' }} remaining).
                    @endif
                </span>
            </div>
        @endif

        {{-- Scope of Work --}}
        @if($quotation->scope_of_work)
            <div class="notes-section">
                <h3>Scope of Work</h3>
                <p>{{ $quotation->scope_of_work }}</p>
            </div>
        @endif

        {{-- Line Items --}}
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">#</th>
                    <th style="width: 45%;">Description</th>
                    <th class="center" style="width: 10%;">Qty</th>
                    <th class="center" style="width: 10%;">Unit</th>
                    <th class="right" style="width: 15%;">Unit Price</th>
                    <th class="right" style="width: 15%;">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $i => $item)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td class="desc">{{ $item->description ?? '—' }}</td>
                        <td class="center">{{ $item->quantity ?? 0 }}</td>
                        <td class="center">{{ $item->unit ?: '—' }}</td>
                        <td class="right">{{ $fmt($item->unit_price) }}</td>
                        <td class="right">{{ $fmt($item->amount) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 24px; color: #9ca3af;">No line items</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{-- Totals Summary --}}
        <div class="summary-grid totals">
            <div class="summary-box">
                <div class="summary-line">
                    <span>Subtotal</span>
                    <span>{{ $fmt($quotation->subtotal) }}</span>
                </div>
                @if((float) ($quotation->tax_rate ?? 0) > 0)
                    <div class="summary-line">
                        <span>Tax ({{ $quotation->tax_rate }}%)</span>
                        <span>{{ $fmt($quotation->tax_amount) }}</span>
                    </div>
                @endif
                @if((float) ($quotation->discount_amount ?? 0) > 0)
                    <div class="summary-line">
                        <span>Discount</span>
                        <span>-{{ $fmt($quotation->discount_amount) }}</span>
                    </div>
                @endif
                <div class="summary-line total">
                    <span>Total</span>
                    <span>{{ $fmt($quotation->total_amount) }}</span>
                </div>
            </div>
        </div>

        {{-- Notes --}}
        @if($quotation->notes)
            <div class="notes-section">
                <h3>Notes</h3>
                <p>{{ $quotation->notes }}</p>
            </div>
        @endif

        {{-- Terms --}}
        @if($quotation->terms_and_conditions)
            <div class="notes-section">
                <h3>Terms &amp; Conditions</h3>
                <p>{{ $quotation->terms_and_conditions }}</p>
            </div>
        @endif

        {{-- Footer --}}
        <div class="quote-footer">
            <p><strong>Thank you for considering our services!</strong></p>
            @if($footerMeta)
                <p>{{ $footerMeta }}</p>
            @endif
        </div>
    </div>
</body>

</html>
