@extends('emails.layouts.brand')

@section('title', 'Your verification code')
@section('heading', 'Your verification code')

@section('content')
    @include('emails.partials.code')
    <p style="margin:0 16px 14px; text-align:center;">It works for {{ $expiresIn ?? '15' }} minutes. Never share it with anyone.</p>
@endsection
