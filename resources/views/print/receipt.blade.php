<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt — {{ $payment->invoice?->invoice_number ?? 'Payment' }}</title>
    @php
        $brandColor = $company?->primary_color ?: '#1d4ed8';
        $companyName = $company?->name ?: config('app.name');
        $logoUrl = $company?->getLogoUrl();
        $fmt = fn ($val) => \App\Support\CurrencyHelper::format($val !== null && $val !== '' ? (float) $val : null);
        $companyMeta = implode(' · ', array_filter([$company?->address, $company?->phone, $company?->email]));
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

        .receipt-container {
            max-width: 640px;
            margin: 24px auto;
            padding: 36px;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
        }

        header.receipt-header {
            text-align: center;
            margin-bottom: 28px;
            border-bottom: 3px solid {{ $brandColor }};
            padding-bottom: 20px;
        }

        header.receipt-header h1 {
            font-size: 26px;
            color: {{ $brandColor }};
            letter-spacing: 3px;
            text-transform: uppercase;
            font-weight: 800;
        }

        header.receipt-header .company-name {
            font-size: 17px;
            color: #374151;
            margin-top: 4px;
            font-weight: 600;
        }

        header.receipt-header .rec-meta {
            font-size: 12px;
            color: #6b7280;
            margin-top: 6px;
        }

        .receipt-body {
            padding: 12px 0;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 9px 0;
            border-bottom: 1px solid #f1f5f9;
        }

        .detail-row .label {
            color: #6b7280;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
            flex-shrink: 0;
        }

        .detail-row .value {
            font-weight: 600;
            color: #111827;
            text-align: right;
            word-break: break-word;
        }

        .detail-row.amount {
            background: #ecfdf5;
            border-radius: 8px;
            padding: 14px 16px;
            border: none;
            margin-top: 16px;
            align-items: center;
        }

        .detail-row.amount .label {
            font-size: 13px;
            color: #059669;
        }

        .detail-row.amount .value {
            font-size: 22px;
            font-weight: 800;
            color: #059669;
        }

        .summary-box {
            margin-top: 22px;
            padding: 16px;
            background: #f9fafb;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
        }

        .summary-box h2 {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #6b7280;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .receipt-stamp {
            text-align: center;
            margin: 28px 0;
        }

        .receipt-stamp .stamp {
            display: inline-block;
            border: 3px solid #059669;
            border-radius: 10px;
            padding: 8px 32px;
            color: #059669;
            font-size: 18px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 3px;
            transform: rotate(-4deg);
        }

        .notes-box {
            background: #f9fafb;
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 20px;
            border: 1px solid #e5e7eb;
        }

        .notes-box h2 {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #6b7280;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .notes-box p {
            color: #374151;
            font-size: 12px;
            white-space: pre-line;
            word-break: break-word;
        }

        .receipt-footer {
            border-top: 1px solid #e5e7eb;
            padding-top: 16px;
            text-align: center;
            color: #6b7280;
            font-size: 11px;
        }

        .receipt-footer p {
            margin-bottom: 4px;
        }

        /* ── Pagination Hygiene ── */
        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-footer-group;
        }

        tr,
        .kpi,
        .summary-box,
        .totals,
        .signature-block,
        header,
        .detail-row,
        .receipt-stamp,
        .notes-box,
        .receipt-footer {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        h2 {
            break-after: avoid;
            page-break-after: avoid;
        }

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

            .receipt-container {
                width: 100%;
                max-width: none;
                padding: 0;
                margin: 0;
                box-shadow: none;
                border-radius: 0;
            }
        }
    </style>
</head>

<body>
    <div class="no-print">
        <div class="toolbar-title">
            <strong>Payment Receipt</strong>{{ $payment->invoice?->invoice_number ? ' — Invoice #' . $payment->invoice->invoice_number : '' }} — ready to print or save as PDF.
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn btn-secondary" onclick="window.close(); if (!window.closed) { window.history.back(); }">Close</button>
        </div>
    </div>

    <div class="receipt-container">
        <header class="receipt-header">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $companyName }}"
                    style="max-height:48px;max-width:200px;margin:0 auto 12px;display:block;">
            @endif
            <h1>Payment Receipt</h1>
            <div class="company-name">{{ $companyName }}</div>
            @if($companyMeta)
                <div class="rec-meta">{{ $companyMeta }}</div>
            @endif
        </header>

        <div class="receipt-body">
            <div class="detail-row">
                <span class="label">Receipt Date</span>
                <span class="value">{{ $payment->payment_date?->format('M d, Y') ?? now()->format('M d, Y') }}</span>
            </div>
            <div class="detail-row">
                <span class="label">Invoice #</span>
                <span class="value">{{ $payment->invoice?->invoice_number ?? '—' }}</span>
            </div>
            <div class="detail-row">
                <span class="label">Client</span>
                <span class="value">{{ $payment->invoice?->client?->name ?? '—' }}</span>
            </div>
            <div class="detail-row">
                <span class="label">Payment Method</span>
                <span class="value">{{ ucwords(str_replace('_', ' ', (string) ($payment->payment_method ?: '—'))) }}</span>
            </div>
            @if($payment->reference)
                <div class="detail-row">
                    <span class="label">Reference #</span>
                    <span class="value">{{ $payment->reference }}</span>
                </div>
            @endif
            <div class="detail-row">
                <span class="label">Recorded By</span>
                <span class="value">{{ $payment->recorder?->name ?? '—' }}</span>
            </div>
            <div class="detail-row amount totals">
                <span class="label">Amount Paid</span>
                <span class="value">{{ $fmt($payment->amount) }}</span>
            </div>

            @if($payment->invoice)
                <div class="summary-box totals">
                    <h2>Invoice Summary</h2>
                    <div class="detail-row" style="border-bottom: 1px solid #e5e7eb;">
                        <span class="label">Invoice Total</span>
                        <span class="value">{{ $fmt($payment->invoice->total_amount) }}</span>
                    </div>
                    <div class="detail-row" style="border-bottom: 1px solid #e5e7eb;">
                        <span class="label">Total Paid</span>
                        <span class="value" style="color: #059669;">{{ $fmt($payment->invoice->amount_paid) }}</span>
                    </div>
                    <div class="detail-row" style="border-bottom: none;">
                        <span class="label">Balance Due</span>
                        <span class="value"
                            style="color: {{ (float) ($payment->invoice->balance_due ?? 0) > 0 ? '#dc2626' : '#059669' }};">{{ $fmt($payment->invoice->balance_due) }}</span>
                    </div>
                </div>
            @endif
        </div>

        <div class="receipt-stamp">
            <span class="stamp">✓ Paid</span>
        </div>

        @if($payment->notes)
            <div class="notes-box">
                <h2>Notes</h2>
                <p>{{ $payment->notes }}</p>
            </div>
        @endif

        <div class="receipt-footer">
            <p><strong>Thank you for your payment!</strong></p>
            <p>{{ $companyName }}</p>
        </div>
    </div>
</body>

</html>
