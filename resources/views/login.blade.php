@extends('layout')
@section('title', 'Belépés')
@section('content')
<section class="panel login">
    @include('partials.brand', ['login' => true])
    <h1>Belépés</h1>
    <form class="stack" method="post" action="{{ route('login') }}">@csrf
        <label>E-mail <input type="email" name="email" autocomplete="username" required value="{{ old('email') }}"></label>
        <label>Jelszó <input type="password" name="password" autocomplete="current-password" required></label>
        <button class="primary">Belépés</button>
    </form>
</section>
@endsection
