@extends('emails.layouts.brand')

@section('title', $total.' item(s) waiting on you')
@section('eyebrow', ucfirst($period).' summary · '.now()->format('d M Y'))
@section('heading', $total.' '.\Illuminate\Support\Str::plural('item', $total).' waiting on you')
@section('button_url', url('/app'))

@section('content')
    <p style="margin:0 16px 18px; text-align:center;">Hello {{ $recipientName }}@if($overdue), <strong style="color:#b91c1c;">{{ $overdue }} overdue</strong>@endif.</p>

    @foreach($projects as $block)
        @include('emails.partials.card-open', ['title' => $block['project']])
        <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
            @foreach($block['items'] as $item)
                <tr>
                    <td style="padding:8px 12px 8px 0; font-size:13px; vertical-align:top; border-top:1px solid #eef1f5;">
                        <strong style="color:#172033;">{{ $item['type_label'] }} {{ $item['reference'] }}</strong><br>
                        {{ \Illuminate\Support\Str::limit($item['title'], 60) }}
                    </td>
                    <td align="right" style="padding:8px 0; font-size:13px; vertical-align:top; white-space:nowrap; border-top:1px solid #eef1f5;">
                        <span style="{{ $item['is_overdue'] ? 'color:#b91c1c; font-weight:600;' : '' }}">{{ $item['due_date'] ? \Carbon\Carbon::parse($item['due_date'])->format('d M') : '—' }}{{ $item['is_overdue'] ? ' (overdue)' : '' }}</span><br>
                        @if(! empty($item['action_url']))<a href="{{ $item['action_url'] }}" style="color:#152d4a; font-weight:600;">Respond</a> · @endif
                        <a href="{{ $item['url'] }}" style="color:#152d4a; font-weight:600;">Open</a>
                    </td>
                </tr>
            @endforeach
        </table>
        @include('emails.partials.card-close')
    @endforeach
@endsection

@section('footer')
    Respond links work without signing in for {{ \App\Services\Collaboration\ActionNotifier::LINK_DAYS }} days, only for you. Change how often you get this summary under <a href="{{ $settingsUrl }}" style="color:#64748b;">your profile → Notifications</a>.
@endsection
