@extends('layout')
@section('title', 'Közzétett beosztás')
@section('content')
<div class="page-heading">
    <div><h1>Közzétett beosztás</h1><p class="muted">{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }} @if($selected) · v{{ $selected->version }}@endif</p></div>
</div>
@include('partials.shift-request-month', ['monthRoute' => 'roster.published', 'monthLabel' => 'A közzétett beosztás hónapja'])
@if($selected)
    @if($versions->count() > 1)
        <nav class="tabs" aria-label="Közzétett verziók">
            @foreach($versions as $version)
                <a href="{{ route('roster.published', ['month' => $month->format('Y-m'), 'version' => $version->version]) }}" @if($version->version === $selected->version) aria-current="page" @endif>v{{ $version->version }}</a>
            @endforeach
        </nav>
    @endif
    @include('partials.roster-revision-table', ['review' => false])
@else
    <p class="notice">Erre a hónapra még nincs közzétett beosztás.</p>
@endif
@endsection
