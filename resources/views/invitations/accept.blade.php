<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accept Invitation — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: radial-gradient(circle at top, #1e293b 0%, #0f172a 70%);
            padding: 16px;
            color: #0f172a;
        }

        .card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 24px 48px -12px rgba(0, 0, 0, 0.35);
            max-width: 440px;
            width: 100%;
            overflow: hidden;
            border-top: 4px solid #1d4ed8;
        }

        .card-body {
            padding: 28px 28px 24px;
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

        .header {
            text-align: center;
            margin-bottom: 20px;
        }

        .header h1 {
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: -0.01em;
            margin-bottom: 4px;
        }

        .header p {
            font-size: 13.5px;
            color: #475569;
            line-height: 1.45;
        }

        .meta-grid {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            margin-bottom: 20px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px 14px;
        }

        .meta-item.full {
            grid-column: 1 / -1;
            padding-bottom: 8px;
            border-bottom: 1px solid #e2e8f0;
        }

        .meta-label {
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            margin-bottom: 2px;
        }

        .meta-value {
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            word-break: break-word;
        }

        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 16px;
        }

        .form-group {
            margin-bottom: 14px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #334155;
            margin-bottom: 5px;
        }

        .form-group input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            color: #0f172a;
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .form-group input:focus {
            border-color: #1d4ed8;
            box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.14);
        }

        .form-group input:focus-visible,
        .btn-accept:focus-visible {
            outline: 2px solid #1d4ed8;
            outline-offset: 2px;
        }

        .helper-text {
            font-size: 12px;
            color: #475569;
            margin-top: 4px;
        }

        .error-text {
            font-size: 12px;
            color: #dc2626;
            margin-top: 4px;
        }

        .btn-accept {
            display: block;
            width: 100%;
            margin-top: 6px;
            padding: 11px 18px;
            background: #1d4ed8;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            transition: opacity 0.15s, transform 0.15s, box-shadow 0.15s;
        }

        .btn-accept:hover {
            opacity: 0.95;
            transform: translateY(-1px);
            box-shadow: 0 8px 20px -6px rgba(29, 78, 216, 0.45);
        }

        .card-footer {
            padding: 12px 28px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            font-size: 12px;
            color: #475569;
        }

        @media (max-width: 480px) {
            .card-body {
                padding: 22px 18px 20px;
            }
            .meta-grid {
                grid-template-columns: 1fr;
            }
            .card-footer {
                padding: 12px 18px;
            }
        }
    </style>
</head>

<body>
    <div class="card">
        <div class="card-body">
            <div class="brand">
                <img src="{{ asset('logo/infrahub-logo-light.png') }}" alt="{{ config('app.name') }}">
            </div>

            <div class="header">
                <h1>Join {{ $company?->name ?? config('app.name') }}</h1>
                <p>Hi <strong>{{ $user->name }}</strong>, set a password to activate your account.</p>
            </div>

            @if($errors->any())
                <div class="alert-error">
                    @foreach($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <div class="meta-grid">
                <div class="meta-item full">
                    <div class="meta-label">Email</div>
                    <div class="meta-value">{{ $user->email }}</div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">Role</div>
                    <div class="meta-value">{{ \App\Models\User::$userTypes[$user->user_type] ?? $user->user_type }}</div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">Expires</div>
                    <div class="meta-value">{{ $invitation->expires_at->format('d M Y, H:i') }}</div>
                </div>
            </div>

            <form method="POST" action="{{ url('/invitation/accept/' . $invitation->token) }}">
                @csrf

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Choose a strong password"
                        autocomplete="new-password" required>
                    <p class="helper-text">Min 8 characters, with uppercase, lowercase, and a number.</p>
                    @error('password')
                        <p class="error-text">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="password_confirmation">Confirm Password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation"
                        placeholder="Re-enter your password" autocomplete="new-password" required>
                </div>

                <button type="submit" class="btn-accept">
                    Join {{ $company?->name ?? config('app.name') }}
                </button>
            </form>
        </div>

        <div class="card-footer">
            Invited by {{ $invitation->inviter?->name ?? 'an administrator' }} &middot; Ignore if you didn't expect this.
        </div>
    </div>
</body>

</html>