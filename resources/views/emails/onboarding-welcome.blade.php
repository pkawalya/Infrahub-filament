@extends('emails.layouts.brand')

@section('title', 'Welcome to InfraHub')
@section('heading', 'Welcome to InfraHub')
@section('button_url', $loginUrl)
@section('button_label', 'Go to sign-in page')

@section('content')
    <p style="margin:0 16px 18px; text-align:center;">Hello {{ $user->name }}, {{ $company->name }} is registered on the {{ $plan->name }} plan with a 14-day free trial.</p>
    @include('emails.partials.card-open', ['title' => 'Your account'])
    @include('emails.partials.rows', ['rows' => [
        'Email' => $user->email,
        'Password' => 'The one you chose when signing up',
        'Company' => $company->name,
        'Plan' => $plan->name,
        'Role' => 'Company Admin',
    ]])
    @include('emails.partials.card-close')
    @include('emails.partials.card-open', ['title' => 'Waiting for approval'])
    <p style="margin:0;">Our team is checking your registration. You will get an email when your account is active, usually within 24 hours.</p>
    @include('emails.partials.card-close')
@endsection
