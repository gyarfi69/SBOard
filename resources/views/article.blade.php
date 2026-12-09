@extends('layout')
@section('title', $article['title'])
@section('content')
<a href="{{ route('help') }}">‹ Súgóközpont</a>
<article class="panel prose">
    <h1>{{ $article['title'] }}</h1>
    @foreach(explode("\n\n", $article['body']) as $paragraph)<p>{{ $paragraph }}</p>@endforeach
    <a class="button" href="{{ route($article['route']) }}">Ugrás a funkcióhoz</a>
</article>
@endsection
