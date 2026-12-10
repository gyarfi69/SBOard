@extends('layout')
@section('title', 'Súgóközpont')
@section('content')
<h1>Súgóközpont</h1>
<form class="toolbar" method="get" action="{{ route('help') }}">
    <label>Keresés a súgóban <input name="q" type="search" value="{{ $query }}" maxlength="120"></label>
    <button class="primary">Keresés</button>
</form>
<div class="help-grid">
    @forelse($articles as $slug => $article)
        <article class="panel"><h2><a data-help-article aria-haspopup="dialog" href="{{ route('help.article', $slug) }}">{{ $article['title'] }}</a></h2><p>{{ explode("\n\n", $article['body'])[0] }}</p></article>
    @empty<p>Nincs találat. Próbálj rövidebb keresőkifejezést.</p>@endforelse
</div>
@endsection
