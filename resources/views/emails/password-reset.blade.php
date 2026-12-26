@extends('emails.layouts.brand')

@section('title', 'Reset your password')
@section('heading', 'Reset your password')
@section('button_url', $resetUrl)
@section('button_label', 'Reset password')

@section('content')
    <p style="margin:0 16px 14px; text-align:center;">Hello {{ $name ?? 'there' }}, use the button to choose a new password. It works for {{ $expiresIn ?? '60' }} minutes.</p>
    <p style="margin:0 16px 14px; text-align:center;">If you did not ask for this, ignore this email. Your password stays the same.</p>
@endsection
