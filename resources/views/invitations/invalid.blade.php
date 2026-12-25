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
        <h1>Invalid or Expired Invitation</h1>
        <p>
            This invitation link is no longer valid. It may have already been accepted, expired, or been revoked.
        </p>
        <p>
            If you need a new invitation, please contact your administrator.
        </p>
        <a href="{{ url('/app/login') }}" class="btn-login">
            Go to Login →
        </a>
        <p class="help-text">
            Already have an account? You can log in directly.
        </p>
    </div>
</body>

</html>