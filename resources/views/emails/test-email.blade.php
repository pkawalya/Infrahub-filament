@extends('emails.layouts.brand')

@section('title', 'Email is working')
@section('heading', 'Email is working')
@section('button_url', $settingsUrl)
@section('button_label', 'Email settings')

@section('content')
    <p style="margin:0 16px 18px; text-align:center;">Hello {{ $recipientName }}, this is a test. Your mail settings are correct.</p>
    @include('emails.partials.card-open', ['title' => 'Settings used'])
    @include('emails.partials.rows', ['rows' => ['SMTP host' => $smtpHost, 'Port' => $smtpPort, 'From' => $fromAddress, 'Sent at' => $sentAt]])
    @include('emails.partials.card-close')
@endsection
