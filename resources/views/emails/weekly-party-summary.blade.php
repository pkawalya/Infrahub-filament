@extends('emails.layouts.brand')

@section('title', 'Weekly Project Summary — '.$project->name)
@section('eyebrow', 'Weekly project summary · week ending '.now()->format('d M Y'))
@section('heading', $project->name)
@section('button_url', $projectUrl)
@section('button_label', 'Open project')

@section('content')
    <p style="margin:0 16px 18px; text-align:center;">{{ $party->label() }}</p>

    @include('emails.partials.card-open', ['title' => 'Required records, last 7 days'])
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
        <tr>
            @foreach(['Met' => ['met', '#047857'], 'Missed' => ['missed', '#b91c1c'], 'Upcoming due' => ['due', '#172033']] as $label => [$key, $color])
                <td width="33%" style="font-size:13px; vertical-align:top;"><strong style="color:#172033; font-size:12px;">{{ $label }}</strong><br><span style="font-size:18px; font-weight:700; color:{{ $color }};">{{ $obligationStats[$key] ?? 0 }}</span></td>
            @endforeach
        </tr>
    </table>
    @include('emails.partials.card-close')

    @include('emails.partials.card-open', ['title' => 'Waiting on your party ('.$openHandOffs->count().')'])
    @if($openHandOffs->isEmpty())
        <p style="margin:0; font-size:13px;">No open RFIs, submittals, NCRs, variations or claim notices are waiting on {{ $party->name }}.</p>
    @else
        <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
            @foreach($openHandOffs as $item)
                <tr>
                    <td style="padding:8px 12px 8px 0; font-size:13px; vertical-align:top; border-top:1px solid #eef1f5;"><strong style="color:#172033;">{{ $item['type_label'] }} {{ $item['reference'] }}</strong><br>{{ \Illuminate\Support\Str::limit($item['title'], 45) }}</td>
                    <td align="right" style="padding:8px 0; font-size:13px; font-weight:600; vertical-align:top; border-top:1px solid #eef1f5; color:{{ ['danger' => '#b91c1c', 'warning' => '#b45309'][$item['badge_color']] ?? '#172033' }};">{{ $item['badge_label'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif
    @include('emails.partials.card-close')
@endsection

@section('footer', 'Sent to the party lead ('.$party->leadEmail().').')
