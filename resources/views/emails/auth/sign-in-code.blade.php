@extends('emails.layouts.brand')

@section('title', 'Your sign-in code')
@section('heading', 'Your sign-in code')

@section('content')
    @include('emails.partials.code')
    <p style="margin:0 16px 18px; text-align:center;">Hello {{ $userName }}, type this code on the sign-in page. It works for {{ $expiryMinutes }} minutes.</p>

    @include('emails.partials.card-open', ['title' => 'Sign-in request'])
    @include('emails.partials.rows', ['rows' => [
        'When' => ($loginTime ?? now()->format('F j, Y, H:i')).' EAT',
        'IP address' => $ipAddress ?? null,
        'Device' => $userAgent ?? null,
    ]])
    @include('emails.partials.card-close')
@endsection

@section('footer', 'Never share this code. If you did not try to sign in, change your password.')
