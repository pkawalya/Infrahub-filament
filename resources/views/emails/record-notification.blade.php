@extends('emails.layouts.brand')

@section('title', $heading)

@section('content')
    <h1 style="margin:0 0 16px; font-size:20px; font-weight:700; color:#0f172a; line-height:1.35;">{{ $heading }}</h1>

    @if($recipientName)
        <p style="margin:0 0 12px; font-size:15px; color:#334155;">Hello {{ $recipientName }},</p>
    @endif

    @if(count($lines) > 1)
        <ul style="margin:0 0 16px; padding-left:20px; font-size:15px; color:#334155; line-height:1.7;">
            @foreach($lines as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    @else
        <p style="margin:0 0 16px; font-size:15px; color:#334155; line-height:1.7;">{{ $lines[0] ?? '' }}</p>
    @endif

    @if($actionUrl)
        <p style="text-align:center; margin:24px 0;">
            <a href="{{ $actionUrl }}" style="display:inline-block; padding:11px 24px; font-size:14px; font-weight:600; color:#ffffff; background:#152d4a; border-radius:8px; text-decoration:none;">Open in InfraHub</a>
        </p>
    @endif

    <p style="margin:16px 0 0; font-size:12px; color:#64748b;">Choose which emails you get in your profile, under Notifications.</p>
@endsection
