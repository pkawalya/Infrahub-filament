@extends('emails.layouts.brand')

@section('title', $templateName ?? 'Notification')

@section('header_action')
    @if(!empty($companyWebsite))
        <a href="{{ $companyWebsite }}"
            style="display:inline-block; padding:8px 20px; font-size:13px; font-weight:600; color:#152d4a; background:linear-gradient(135deg, #e8a229, #d4911e); border-radius:8px; text-decoration:none;">
            Visit Website
        </a>
    @else
        <a href="{{ config('app.url') }}/app"
            style="display:inline-block; padding:8px 20px; font-size:13px; font-weight:600; color:#152d4a; background:linear-gradient(135deg, #e8a229, #d4911e); border-radius:8px; text-decoration:none;">
            Log in
        </a>
    @endif
@endsection

@section('content')
    {{-- Company logo at top of content if available --}}
    @if(!empty($companyLogoUrl))
        <div style="text-align:center; margin-bottom:24px;">
            <img src="{{ $companyLogoUrl }}" alt="{{ $companyName }}" style="max-height:48px; max-width:200px;">
        </div>
    @endif

    {!! $body !!}

    @if(!empty($actionUrl))
        <p style="text-align:center; margin:24px 0 0;">
            <a href="{{ $actionUrl }}" style="display:inline-block; padding:11px 24px; font-size:14px; font-weight:600; color:#ffffff; background:#152d4a; border-radius:8px; text-decoration:none;">Open in InfraHub</a>
        </p>
    @endif
@endsection