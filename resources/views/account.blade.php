@extends('layout')
@section('title', 'Saját fiók')
@section('content')
<h1>Saját fiók</h1>
<section class="panel">
    <h2>Megjelenés</h2>
    <p>{{ auth()->user()->name }} · {{ auth()->user()->email }}</p>
    <form class="toolbar" method="post" action="{{ route('account.theme') }}">@csrf @method('PUT')
        <label>Téma <select name="theme">
            @foreach(['system' => 'Rendszer szerint', 'light' => 'Világos', 'dark' => 'Sötét'] as $value => $label)
                <option value="{{ $value }}" @selected(auth()->user()->theme === $value)>{{ $label }}</option>
            @endforeach
        </select></label>
        <button class="primary">Mentés</button>
    </form>
</section>
@endsection
