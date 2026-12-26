@extends('emails.layouts.brand')

@section('title', $heading)
@section('heading', $heading)
@if($actionUrl)
    @section('button_url', $actionUrl)
    @section('button_label', $actionLabel)
@endif

@section('content')
    @if($recipientName)
        <p style="margin:0 16px 8px; text-align:center;">Hello {{ $recipientName }},</p>
    @endif

    @if(count($lines) === 1)
        <p style="margin:0 16px 18px; text-align:center;">{{ $lines[0] }}</p>
    @elseif($lines)
        @include('emails.partials.card-open')
        @foreach($lines as $line)
            <p style="margin:0; padding:8px 0; color:#172033; {{ $loop->last ? '' : 'border-bottom:1px solid #eef1f5;' }}">{{ $line }}</p>
        @endforeach
        @include('emails.partials.card-close')
    @endif

    @if($rows)
        @include('emails.partials.card-open')
        @include('emails.partials.rows')
        @include('emails.partials.card-close')
    @endif
@endsection

@section('footer', $footer)
