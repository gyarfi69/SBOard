@extends('layout')
@section('title', 'Párosítási szabályok')
@section('content')
<div class="page-heading">
    <h1>Párosítási szabályok</h1>
    <a class="button" data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'parositasok') }}">A párosítás súgója</a>
</div>
@if($people->where('active', true)->count() >= 2)
    <details class="panel" @if($errors->any()) open @endif>
        <summary>Új szabály</summary>
        <form class="fields" method="post" action="{{ route('pairing.store') }}">@csrf
            @foreach(['first_person_id' => 'Első munkatárs', 'second_person_id' => 'Második munkatárs'] as $name => $label)
                <label>{{ $label }}
                    <select name="{{ $name }}" required>
                        <option value="">Válassz munkatársat</option>
                        @foreach($people->where('active', true) as $person)
                            <option value="{{ $person->id }}" @selected(old($name) == $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <label>Szabály <select name="kind">
                <option value="ban" @selected(old('kind') === 'ban')>Párosítási tiltás</option>
                <option value="prefer" @selected(old('kind') === 'prefer')>Együttműködési preferencia</option>
            </select></label>
            <label>Kezdőnap <input type="date" name="starts_on" required value="{{ old('starts_on', $today) }}"></label>
            <label>Zárónap (beleértve) <input type="date" name="ends_on" value="{{ old('ends_on') }}"></label>
            <label class="pairing-reason">Vezetői indok <textarea name="reason" maxlength="2000" rows="3" autocomplete="off"></textarea>
                <small>Tiltásnál kötelező. Az indokot csak az osztály osztályvezetői jogosultságával lehet megnyitni.</small>
            </label>
            <button type="submit" class="primary">Szabály mentése</button>
        </form>
    </details>
@endif
<section class="panel table-scroll" tabindex="0" aria-label="Rögzített párosítási szabályok">
    <table>
        <thead><tr><th scope="col">Páros</th><th scope="col">Szabály</th><th scope="col">Hatály</th><th scope="col">Vezetői indok</th><th scope="col">Állapot</th></tr></thead>
        <tbody>
        @forelse($rules as $rule)
            <tr>
                <th scope="row">{{ $people[$rule->first_person_id]->name }}<br>{{ $people[$rule->second_person_id]->name }}</th>
                <td>{{ $rule->kind === 'ban' ? 'Párosítási tiltás' : 'Együttműködési preferencia' }}</td>
                <td>{{ $rule->starts_on }} – {{ $rule->ends_on ?? 'visszavonásig' }}</td>
                <td>
                    @if($rule->reason !== null)
                        <details><summary>Indok megnyitása</summary><p class="private-reason">{{ $rule->reason }}</p></details>
                    @else – @endif
                </td>
                <td>
                    @if($rule->active)
                        <form method="post" action="{{ route('pairing.deactivate', ['rule' => $rule->id]) }}">@csrf @method('PUT')
                            <button type="submit">Inaktiválás</button>
                        </form>
                    @else Inaktív @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5">Még nincs párosítási szabály.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
{{ $rules->links() }}
@endsection
