@extends('layout')
@section('title', 'Asszisztens')
@section('content')
<h1>Asszisztens</h1>
<section class="panel prose">
    <p>Az SBOard használatáról kérdezhetsz. A kérdést AI-szolgáltató dolgozza fel, ezért személyzeti és betegadatokat ne adj meg.</p>
    @if($enabled)
    <form class="stack" method="post" action="{{ route('assistant.ask') }}">@csrf
        <label>Kérdés <textarea name="question" required maxlength="600" rows="3"></textarea></label>
        <button class="primary">Kérdés elküldése</button>
    </form>
    @else<p>Az AI-szolgáltatás még nincs beállítva. Kereshetsz a <a href="{{ route('help') }}">Súgóközpontban</a>.</p>@endif
    @if(session()->has('assistant_answer'))
        @php $answer = (require resource_path('knowledge/articles.php'))[session('assistant_answer')] ?? null; @endphp
        <div class="notice" role="status">
            @if($answer)
                <h2>{{ $answer['title'] }}</h2>
                @foreach(explode("\n\n", $answer['body']) as $paragraph)<p>{{ $paragraph }}</p>@endforeach
                <a data-help-article aria-haspopup="dialog" href="{{ route('help.article', session('assistant_answer')) }}">Forráscikk megnyitása</a>
            @else<p>Az SBOard dokumentált működéséről tudok válaszolni. Kérdezz egy konkrét funkcióról vagy keresd meg a súgóban.</p>@endif
        </div>
    @endif
</section>
@endsection
