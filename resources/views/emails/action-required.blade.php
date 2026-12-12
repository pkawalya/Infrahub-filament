<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1e293b; background: #f8fafc; margin: 0; padding: 24px; }
        .card { max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
        .hdr { background: #0f766e; color: #ffffff; padding: 18px 24px; }
        .hdr h1 { margin: 0; font-size: 17px; font-weight: 700; }
        .hdr p { margin: 4px 0 0; font-size: 13px; opacity: 0.9; }
        .body { padding: 22px 24px; font-size: 14px; line-height: 1.5; }
        .meta { background: #f1f5f9; border-radius: 8px; padding: 12px 14px; margin: 12px 0; font-size: 13px; }
        .meta b { color: #0f172a; }
        .summary { color: #334155; white-space: pre-line; margin: 12px 0; }
        .btn { display: inline-block; background: #0f766e; color: #ffffff !important; text-decoration: none; padding: 11px 20px; border-radius: 6px; font-size: 14px; font-weight: 600; }
        .link { display: inline-block; margin-left: 12px; color: #0f766e !important; font-size: 13px; }
        .ftr { padding: 14px 24px; background: #f8fafc; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
<div class="card">
    <div class="hdr">
        <h1>{{ $typeLabel }} {{ $reference }} is waiting on you</h1>
        <p>{{ $projectName }}</p>
    </div>
    <div class="body">
        <p>Hello {{ $recipientName }},</p>
        <div class="meta">
            <b>{{ $reference }}</b> — {{ $title }}<br>
            @if($due)
                Response due: <b>{{ \Carbon\Carbon::parse($due)->format('D d M Y') }}</b>
            @endif
        </div>
        @if($summary)
            <div class="summary">{{ $summary }}</div>
        @endif
        <p style="margin-top:20px;">
            @if($actionUrl)
                <a class="btn" href="{{ $actionUrl }}">{{ $actionLabel }}</a>
                <a class="link" href="{{ $openUrl }}">Open in InfraHub</a>
            @else
                <a class="btn" href="{{ $openUrl }}">Open in InfraHub</a>
            @endif
        </p>
    </div>
    <div class="ftr">
        @if($actionUrl)
            The response button works without signing in for {{ \App\Services\Collaboration\ActionNotifier::LINK_DAYS }} days, only for you and only while this item is waiting on you. Do not forward this email.<br>
        @endif
        You can turn these emails off under your profile → Notifications.
    </div>
</div>
</body>
</html>
