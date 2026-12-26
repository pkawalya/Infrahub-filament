<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice {{ $invoice->invoice_number ?? '' }}</title>
    @php
        $brandColor = $company?->primary_color ?: '#1d4ed8';
        $companyName = $company?->name ?: config('app.name');
        $logoUrl = $company?->getLogoUrl();
        $fmt = fn ($val) => \App\Support\CurrencyHelper::format($val !== null && $val !== '' ? (float) $val : null);
        $statusKey = (string) ($invoice->status ?? 'draft');
        $statusLabel = \App\Models\Invoice::$statuses[$statusKey] ?? ucfirst(str_replace('_', ' ', $statusKey));
        $items = $invoice->items ?? collect();
        $payments = $invoice->payments ?? collect();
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

        .invoice-container {
            max-width: 820px;
            margin: 24px auto;
            padding: 36px;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
        }

        /* ── Header ── */
        header.invoice-header {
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

        .invoice-badge {
            text-align: right;
            flex-shrink: 0;
        }

        .invoice-badge h2 {
            font-size: 30px;
            font-weight: 800;
            color: {{ $brandColor }};
            letter-spacing: 2px;
            text-transform: uppercase;
            line-height: 1.1;
        }

        .invoice-badge .inv-number {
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

        .status-partially_paid {
            background: #fef3c7;
            color: #d97706;
        }

        .status-paid {
            background: #d1fae5;
            color: #059669;
        }

        .status-overdue {
            background: #fee2e2;
            color: #dc2626;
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
            margin-bottom: 28px;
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

        .summary-line.balance {
            background: #fef2f2;
            padding: 10px 12px;
            border-radius: 6px;
            border: none;
            color: #dc2626;
            font-weight: 700;
        }

        .summary-line.balance.paid {
            background: #d1fae5;
            color: #059669;
        }

        /* ── Notes & Payments ── */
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

        .payments-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            font-size: 12px;
        }

        .payments-table th {
            text-align: left;
            padding: 6px 0;
            font-size: 11px;
            color: #6b7280;
            border-bottom: 1px solid #e5e7eb;
        }

        .payments-table th.right,
        .payments-table td.right {
            text-align: right;
            white-space: nowrap;
        }

        .payments-table td {
            padding: 6px 0;
            border-bottom: 1px solid #f1f5f9;
        }

        /* ── Footer ── */
        .invoice-footer {
            border-top: 1px solid #e5e7eb;
            padding-top: 16px;
            text-align: center;
            color: #6b7280;
            font-size: 11px;
        }

        .invoice-footer p {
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
        .notes-section,
        .invoice-footer {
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

            .invoice-container {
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
            <strong>Invoice {{ $invoice->invoice_number ? '#' . $invoice->invoice_number : '' }}</strong> — ready to print or save as PDF.
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn btn-secondary" onclick="window.close(); if (!window.closed) { window.history.back(); }">Close</button>
        </div>
    </div>

    <div class="invoice-container">
        {{-- Header --}}
        <header class="invoice-header">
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
            <div class="invoice-badge">
                <h2>Invoice</h2>
                <div class="inv-number"># {{ $invoice->invoice_number ?? '—' }}</div>
                <span class="status-badge status-{{ $statusKey }}">{{ $statusLabel }}</span>
            </div>
        </header>

        {{-- Client + Project Meta --}}
        <div class="meta-grid">
            <div class="meta-box">
                <h3>Bill To</h3>
                @if($invoice->client)
                    <p class="name">{{ $invoice->client->name ?? '—' }}</p>
                    @if($invoice->client->company_name)
                        <p>{{ $invoice->client->company_name }}</p>
                    @endif
                    @if($invoice->client->email)
                        <p>{{ $invoice->client->email }}</p>
                    @endif
                    @if($invoice->client->phone)
                        <p>{{ $invoice->client->phone }}</p>
                    @endif
                    @if($invoice->client->address)
                        <p>{{ $invoice->client->address }}</p>
                    @endif
                @else
                    <p class="name">—</p>
                @endif
            </div>
            <div class="meta-box">
                <h3>Project Details</h3>
                @if($invoice->cdeProject)
                    <p class="name">{{ $invoice->cdeProject->name ?? '—' }}</p>
                    @if($invoice->cdeProject->code)
                        <p>Code: {{ $invoice->cdeProject->code }}</p>
                    @endif
                @endif
                @if($invoice->workOrder)
                    <p>WO: {{ $invoice->workOrder->wo_number ?? '—' }} — {{ $invoice->workOrder->title ?? '' }}</p>
                @endif
                @if(!$invoice->cdeProject && !$invoice->workOrder)
                    <p class="name">—</p>
                @endif
            </div>
        </div>

        {{-- Dates --}}
        <div class="dates-row">
            <div class="date-item">
                <div class="label">Issue Date</div>
                <div class="value">{{ $invoice->issue_date?->format('M d, Y') ?? '—' }}</div>
            </div>
            <div class="date-item">
                <div class="label">Due Date</div>
                <div class="value">{{ $invoice->due_date?->format('M d, Y') ?? '—' }}</div>
            </div>
            <div class="date-item">
                <div class="label">Payment Terms</div>
                <div class="value">
                    {{ $invoice->due_date && $invoice->issue_date ? ((int) abs($invoice->issue_date->diffInDays($invoice->due_date))) . ' days' : '—' }}
                </div>
            </div>
        </div>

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
                        <td colspan="6" style="text-align: center; padding: 24px; color: #9ca3af;">No line items added — see totals below</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{-- Totals Summary --}}
        <div class="summary-grid totals">
            <div class="summary-box">
                <div class="summary-line">
                    <span>Subtotal</span>
                    <span>{{ $fmt($invoice->subtotal) }}</span>
                </div>
                @if((float) ($invoice->tax_rate ?? 0) > 0)
                    <div class="summary-line">
                        <span>Tax ({{ $invoice->tax_rate }}%)</span>
                        <span>{{ $fmt($invoice->tax_amount) }}</span>
                    </div>
                @endif
                @if((float) ($invoice->discount_amount ?? 0) > 0)
                    <div class="summary-line">
                        <span>Discount</span>
                        <span>-{{ $fmt($invoice->discount_amount) }}</span>
                    </div>
                @endif
                <div class="summary-line total">
                    <span>Total</span>
                    <span>{{ $fmt($invoice->total_amount) }}</span>
                </div>
                <div class="summary-line">
                    <span>Amount Paid</span>
                    <span>{{ $fmt($invoice->amount_paid) }}</span>
                </div>
                <div class="summary-line balance {{ (float) ($invoice->balance_due ?? 0) <= 0 ? 'paid' : '' }}">
                    <span>Balance Due</span>
                    <span>{{ $fmt($invoice->balance_due) }}</span>
                </div>
            </div>
        </div>

        {{-- Payment History --}}
        @if($payments->count() > 0)
            <div class="notes-section">
                <h3>Payment History</h3>
                <table class="payments-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Method</th>
                            <th>Ref</th>
                            <th class="right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $payment)
                            <tr>
                                <td>{{ $payment->payment_date?->format('M d, Y') ?? '—' }}</td>
                                <td>{{ ucwords(str_replace('_', ' ', (string) ($payment->payment_method ?: '—'))) }}</td>
                                <td>{{ $payment->reference ?: '—' }}</td>
                                <td class="right" style="font-weight: 600; color: #059669;">{{ $fmt($payment->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- Notes --}}
        @if($invoice->notes)
            <div class="notes-section">
                <h3>Notes</h3>
                <p>{{ $invoice->notes }}</p>
            </div>
        @endif

        {{-- Terms --}}
        @if($invoice->terms_and_conditions)
            <div class="notes-section">
                <h3>Terms &amp; Conditions</h3>
                <p>{{ $invoice->terms_and_conditions }}</p>
            </div>
        @endif

        {{-- Footer --}}
        <div class="invoice-footer">
            <p><strong>Thank you for your business!</strong></p>
            @if($footerMeta)
                <p>{{ $footerMeta }}</p>
            @endif
        </div>
    </div>
</body>

</html>
