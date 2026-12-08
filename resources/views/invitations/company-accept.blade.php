<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invitation to {{ $company?->name }} — InfraHub</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f8fafc; font-family: Inter, system-ui, sans-serif; color: #0f172a; }
        .card { width: 100%; max-width: 30rem; margin: 1rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem; padding: 2rem; box-shadow: 0 10px 30px -12px rgba(15, 23, 42, .15); }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { color: #475569; line-height: 1.55; margin: .5rem 0; }
        .meta { background: #f1f5f9; border-radius: .75rem; padding: .75rem 1rem; margin: 1rem 0; font-size: .9rem; }
        .meta div { margin: .2rem 0; } .meta b { color: #0f172a; }
        .actions { display: flex; gap: .75rem; margin-top: 1.5rem; }
        button { flex: 1; padding: .7rem 1rem; border-radius: .6rem; font-weight: 600; font-size: .95rem; cursor: pointer; border: 1px solid #cbd5e1; background: #fff; color: #334155; }
        button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .error { background: #fef2f2; color: #b91c1c; border-radius: .6rem; padding: .6rem .8rem; font-size: .9rem; }
    </style>
</head>
<body>
    <div class="card">
        @if (session('error'))<div class="error">{{ session('error') }}</div>@endif

        @if ($invitation->isPending())
            <h1>Join {{ $company?->name }}?</h1>
            <p>{{ $invitation->inviter?->name ?? 'An administrator' }} invited you to work with {{ $company?->name }} on InfraHub, using your existing account.</p>
            <div class="meta">
                <div>Access level: <b>{{ $level }}</b></div>
                @if ($projects)<div>Projects: <b>{{ implode(', ', $projects) }}</b></div>@endif
                <div>Expires: {{ $invitation->expires_at->format('d M Y') }}</div>
            </div>
            <p>Your other companies are not affected. You can switch between companies from the top bar.</p>
            <div class="actions">
                <form method="POST" action="{{ route('company-invitation.decline', $invitation->token) }}" style="flex:1;display:flex">@csrf<button type="submit">Decline</button></form>
                <form method="POST" action="{{ route('company-invitation.accept', $invitation->token) }}" style="flex:1;display:flex">@csrf<button type="submit" class="primary">Accept &amp; open</button></form>
            </div>
        @else
            <h1>This invitation is no longer open</h1>
            <p>It was already used, withdrawn, or has expired. Ask {{ $company?->name ?? 'the company' }} to invite you again if you still need access.</p>
            <div class="actions"><a href="/app" style="flex:1"><button type="button" class="primary">Go to InfraHub</button></a></div>
        @endif
    </div>
</body>
</html>
