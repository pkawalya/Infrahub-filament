<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invitation Invalid — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0f172a 100%);
            padding: 20px;
        }

        .card {
            background: #ffffff;
            border-radius: 16px;
            border-top: 4px solid #1d4ed8;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            max-width: 440px;
            width: 100%;
            text-align: center;
            padding: 36px 28px;
        }

        .brand {
            display: flex;
            justify-content: center;
            margin-bottom: 18px;
        }

        .brand img {
            height: 36px;
            width: auto;
            object-fit: contain;
        }

        h1 {
            color: #0f172a;
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        p {
            color: #475569;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 18px;
        }

        .btn-login {
            display: inline-block;
            padding: 11px 28px;
            background: #1d4ed8;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: opacity 0.15s ease, transform 0.15s ease;
        }

        .btn-login:hover {
            opacity: 0.95;
            transform: translateY(-1px);
        }

        .btn-login:focus-visible {
            outline: 2px solid #1d4ed8;
            outline-offset: 2px;
        }

        .help-text {
            margin-top: 18px;
            margin-bottom: 0;
            font-size: 12.5px;
            color: #475569;
        }
    </style>
</head>

<body>
    <div class="card">
        <div class="brand">
            <img src="{{ asset('logo/infrahub-logo-light.png') }}" alt="{{ config('app.name') }}">
        </div>
        @if(session('renewed'))
            <h1>Check your inbox</h1>
            <p>If your invitation is still open, a new link is on its way to your email address. Look in the spam folder too.</p>
        @elseif($joined ?? false)
            <h1>You have already joined</h1>
            <p>This link has done its job. Sign in with your email and password.</p>
            <a href="{{ url('/app/login') }}" class="btn-login">Sign in</a>
            <p class="help-text"><a href="{{ url('/app/password-reset/request') }}">Forgot your password?</a></p>
        @elseif($canRenew ?? false)
            <h1>This link has expired</h1>
            <p>We can email you a new one right away.</p>
            <form method="POST" action="{{ route('invitation.renew', $token) }}">
                @csrf
                <button type="submit" class="btn-login">Send me a new link</button>
            </form>
        @else
            <h1>This invitation no longer works</h1>
            <p>It may have been used already, or been withdrawn. Ask the person who invited you for a new one.</p>
            <a href="{{ url('/app/login') }}" class="btn-login">Go to sign in</a>
        @endif
    </div>
</body>

</html>