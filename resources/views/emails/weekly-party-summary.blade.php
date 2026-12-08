<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1e293b; background: #f8fafc; margin: 0; padding: 24px; }
        .card { max-width: 640px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
        .hdr { background: #1d4ed8; color: #ffffff; padding: 20px 24px; }
        .hdr h1 { margin: 0; font-size: 18px; font-weight: 700; }
        .hdr p { margin: 4px 0 0; font-size: 13px; opacity: 0.9; }
        .body { padding: 24px; }
        .kpi-row { display: flex; gap: 12px; margin-bottom: 20px; }
        .kpi { flex: 1; background: #f1f5f9; border-radius: 8px; padding: 12px; text-align: center; }
        .kpi .num { font-size: 22px; font-weight: 700; color: #0f172a; }
        .kpi .lbl { font-size: 11px; text-transform: uppercase; color: #64748b; margin-top: 2px; }
        .kpi.danger .num { color: #dc2626; }
        .kpi.success .num { color: #059669; }
        h2 { font-size: 14px; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; margin: 20px 0 8px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; color: #475569; font-weight: 600; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 600; }
        .badge-danger { background: #fee2e2; color: #b91c1c; }
        .badge-warning { background: #fef3c7; color: #b45309; }
        .badge-info { background: #e0e7ff; color: #1d4ed8; }
        .btn { display: inline-block; margin-top: 20px; background: #1d4ed8; color: #ffffff !important; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; }
        .ftr { padding: 14px 24px; background: #f8fafc; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
<div class="card">
    <div class="hdr">
        <h1>Weekly Project Summary — {{ $project->name }}</h1>
        <p>{{ $party->label() }} · Week ending {{ now()->format('d M Y') }}</p>
    </div>

    <div class="body">
        <h2>Required Records (Last 7 Days)</h2>
        <div class="kpi-row">
            <div class="kpi success">
                <div class="num">{{ $obligationStats['met'] ?? 0 }}</div>
                <div class="lbl">Met</div>
            </div>
            <div class="kpi danger">
                <div class="num">{{ $obligationStats['missed'] ?? 0 }}</div>
                <div class="lbl">Missed</div>
            </div>
            <div class="kpi">
                <div class="num">{{ $obligationStats['due'] ?? 0 }}</div>
                <div class="lbl">Upcoming Due</div>
            </div>
        </div>

        <h2>Open Hand-Offs Waiting on Your Party ({{ $openHandOffs->count() }})</h2>
        @if($openHandOffs->isEmpty())
            <p style="font-size: 13px; color: #64748b;">No open RFIs, submittals, NCRs, variations, or claim notices are currently waiting on {{ $party->name }}.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Ref</th>
                        <th>Title</th>
                        <th>Deadline</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($openHandOffs as $item)
                        <tr>
                            <td>{{ $item['type_label'] }}</td>
                            <td><strong>{{ $item['reference'] }}</strong></td>
                            <td>{{ \Illuminate\Support\Str::limit($item['title'], 45) }}</td>
                            <td>
                                <span class="badge badge-{{ $item['badge_color'] === 'danger' ? 'danger' : ($item['badge_color'] === 'warning' ? 'warning' : 'info') }}">
                                    {{ $item['badge_label'] }}
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <a href="{{ $projectUrl }}" class="btn">Open Project in InfraHub</a>
    </div>

    <div class="ftr">
        Sent automatically to party lead ({{ $party->leadEmail() }}) by InfraHub Governance.
    </div>
</div>
</body>
</html>
