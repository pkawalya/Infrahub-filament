<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1e293b; background: #f8fafc; margin: 0; padding: 24px; }
        .card { max-width: 680px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
        .hdr { background: #0f766e; color: #ffffff; padding: 18px 24px; }
        .hdr h1 { margin: 0; font-size: 17px; font-weight: 700; }
        .hdr p { margin: 4px 0 0; font-size: 13px; opacity: 0.9; }
        .body { padding: 20px 24px; }
        h2 { font-size: 13px; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; margin: 18px 0 8px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { text-align: left; padding: 7px 9px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        th { background: #f8fafc; color: #475569; font-weight: 600; }
        .over { color: #b91c1c; font-weight: 600; }
        a { color: #0f766e; }
        .ftr { padding: 14px 24px; background: #f8fafc; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
<div class="card">
    <div class="hdr">
        <h1>{{ $total }} item(s) waiting on you</h1>
        <p>{{ ucfirst($period) }} summary for {{ $recipientName }}{{ $overdue ? " · {$overdue} overdue" : '' }}</p>
    </div>
    <div class="body">
        @foreach($projects as $block)
            <h2>{{ $block['project'] }}</h2>
            <table>
                <thead><tr><th>Item</th><th>Title</th><th>Due</th><th></th></tr></thead>
                <tbody>
                @foreach($block['items'] as $item)
                    <tr>
                        <td>{{ $item['type_label'] }} {{ $item['reference'] }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($item['title'], 60) }}</td>
                        <td class="{{ $item['is_overdue'] ? 'over' : '' }}">
                            {{ $item['due_date'] ? \Carbon\Carbon::parse($item['due_date'])->format('d M') : '—' }}{{ $item['is_overdue'] ? ' (overdue)' : '' }}
                        </td>
                        <td>
                            @if(! empty($item['action_url']))<a href="{{ $item['action_url'] }}">Respond</a> · @endif
                            <a href="{{ $item['url'] }}">Open</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endforeach
    </div>
    <div class="ftr">
        Respond links work without signing in for {{ \App\Services\Collaboration\ActionNotifier::LINK_DAYS }} days, only for you. Change how often you get this summary under <a href="{{ $settingsUrl }}">your profile → Notifications</a>.
    </div>
</div>
</body>
</html>
