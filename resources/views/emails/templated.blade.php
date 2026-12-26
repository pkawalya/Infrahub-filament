@extends('emails.layouts.brand')

@section('title', $heading ?? $templateName)
@if($heading)
    @section('heading', $heading)
@endif
@if($actionUrl)
    @section('button_url', $actionUrl)
    @section('button_label', $actionLabel ?? 'Open in InfraHub')
@endif

@section('content')
    {!! $body !!}
@endsection
