@extends('layout')
@section('title', 'Osztályok')
@section('content')
<div class="page-heading">
    <h1>Osztályok</h1>
    @if(auth()->user()->is_superadmin)<a class="button primary" href="{{ route('departments.admin') }}">Osztályok kezelése</a>@endif
</div>
<div class="help-grid">
    @forelse($departments as $department)
        <article class="panel">
            <h2>{{ $department->name }}</h2>
            <a class="button" href="{{ route('roster', ['department' => $department->slug]) }}">Beosztás megnyitása</a>
        </article>
    @empty
        <p>Még egyik osztályhoz sincs hozzáférésed.</p>
    @endforelse
</div>
@endsection
