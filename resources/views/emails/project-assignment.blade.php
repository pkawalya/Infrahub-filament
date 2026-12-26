@extends('emails.layouts.brand')

@section('title', "You've been added to {$project->name}")
@section('heading', "You've been added to {$project->name}")
@section('button_url', $projectUrl)
@section('button_label', 'Open project')

@section('content')
    <p style="margin:0 16px 18px; text-align:center;">{{ $assignedBy->name }} added you to this project.</p>
    @if($project->description)
        @include('emails.partials.card-open', ['title' => 'About the project'])
        <p style="margin:0;">{{ Str::limit(html_entity_decode(strip_tags($project->description)), 200) }}</p>
        @include('emails.partials.card-close')
    @endif
@endsection
