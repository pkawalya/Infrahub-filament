@extends('emails.layouts.brand')

@section('title', $typeLabel.' '.$reference.' is waiting on you')
@section('eyebrow', $projectName)
@section('heading', $typeLabel.' '.$reference.' is waiting on you')
@section('button_url', $actionUrl ?: $openUrl)
@section('button_label', $actionUrl ? $actionLabel : 'Open in InfraHub')

@section('content')
    <p style="margin:0 16px 18px; text-align:center;">Hello {{ $recipientName }}, please have a look at this item.</p>

    @include('emails.partials.card-open', ['title' => null])
    <p style="margin:0 0 4px; font-weight:700; color:#172033;">{{ $reference }} — {{ $title }}</p>
    @if($due)
        <p style="margin:0 0 4px;">Response due: <strong style="color:#172033;">{{ \Carbon\Carbon::parse($due)->format('D d M Y') }}</strong></p>
    @endif
    @if($summary)
        <p style="margin:10px 0 0; white-space:pre-line;">{{ $summary }}</p>
    @endif
    @include('emails.partials.card-close')

    @if($actionUrl)
        <p style="margin:0 16px 14px; text-align:center;"><a href="{{ $openUrl }}" style="color:#152d4a; font-weight:600;">Open in InfraHub</a></p>
    @endif
@endsection

@section('footer')
    @if($actionUrl)
        The response button works without signing in for {{ \App\Services\Collaboration\ActionNotifier::LINK_DAYS }} days, only for you and only while this item is waiting on you. Do not forward this email.<br>
    @endif
    You can turn these emails off under your profile → Notifications.
@endsection
