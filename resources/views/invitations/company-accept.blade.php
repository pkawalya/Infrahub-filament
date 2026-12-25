<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invitation to {{ $company?->name }} — InfraHub</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #0f172a; font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; color: #0f172a; padding: 1rem; }
        .card { width: 100%; max-width: 28rem; background: #fff; border: 1px solid #e2e8f0; border-top: 4px solid #1d4ed8; border-radius: 1rem; padding: 1.75rem; box-shadow: 0 20px 40px -12px rgba(0, 0, 0, .35); }
        .brand { display: flex; justify-content: center; margin-bottom: 1.25rem; }
        .brand img { height: 34px; width: auto; object-fit: contain; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; text-align: center; }
        p { color: #475569; line-height: 1.55; margin: .5rem 0; font-size: .925rem; }
        .meta { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: .75rem; padding: .75rem 1rem; margin: 1rem 0; font-size: .875rem; }
        .meta div { margin: .25rem 0; } .meta b { color: #0f172a; }
        .actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.25rem; }
        .btn, button { flex: 1 1 8rem; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; padding: .7rem 1rem; border-radius: .6rem; font-weight: 600; font-size: .925rem; font-family: inherit; cursor: pointer; border: 1px solid #cbd5e1; background: #fff; color: #334155; }
        .btn.primary, button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .btn:focus-visible, button:focus-visible { outline: 2px solid #1d4ed8; outline-offset: 2px; }
        .error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; border-radius: .6rem; padding: .6rem .8rem; font-size: .875rem; margin-bottom: .75rem; }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">
            <img src="{{ asset('logo/infrahub-logo-light.png') }}" alt="InfraHub">
        </div>
        @if (session('error'))<div class="error">{{ session('error') }}</div>@endif

        @if ($invitation->isPending())
            <h1>Join {{ $company?->name }}?</h1>
            <p>{{ $invitation->inviter?->name ?? 'An administrator' }} invited you to work with {{ $company?->name }} on InfraHub, using your existing account.</p>
            <div class="meta">
                <div>Access level: <b>{{ $level }}</b></div>
                @if ($projects)<div>Projects: <b>{{ implode(', ', $projects) }}</b></div>@endif
                <div>Expires: <b>{{ $invitation->expires_at->format('d M Y') }}</b></div>
            </div>
            <p>Your other companies are not affected. You can switch between companies from the top bar.</p>
            <div class="actions">
                <form method="POST" action="{{ route('company-invitation.decline', $invitation->token) }}" style="flex:1 1 8rem;display:flex">@csrf<button type="submit">Decline</button></form>
                <form method="POST" action="{{ route('company-invitation.accept', $invitation->token) }}" style="flex:1 1 8rem;display:flex">@csrf<button type="submit" class="primary">Accept &amp; open</button></form>
            </div>
        @else
            <h1>This invitation is no longer open</h1>
            <p>It was already used, withdrawn, or has expired. Ask {{ $company?->name ?? 'the company' }} to invite you again if you still need access.</p>
            <div class="actions"><a href="/app" class="btn primary">Go to InfraHub</a></div>
        @endif
    </div>
</body>
</html>
