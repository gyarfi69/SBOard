<details class="panel" @if(($open ?? false) || old('shift_scope')) open @endif>
    <summary id="napi-beosztasi-tiltas">Napi beosztási tiltás rögzítése</summary>
    <form class="fields" method="post" action="{{ route('absences.create') }}">
        @csrf
        <label>Munkatárs <select name="person_id" required>
            @foreach($eligiblePeople as $person)
                <option value="{{ $person->id }}" @selected(old('person_id') == $person->id)>{{ $person->name }}</option>
            @endforeach
        </select></label>
        <label>Nap <input type="date" name="blocked_on" required value="{{ old('blocked_on', $blockedDate) }}"></label>
        <label>Melyik műszakba nem osztható be? <select name="shift_scope" required>
            @foreach(\App\Services\RosterRules::ABSENCE_SCOPES as $key => $label)
                <option value="{{ $key }}" @selected(old('shift_scope', 'all') === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <p>A tiltás az ezen a napon kezdődő műszakokra vonatkozik.</p>
        <button class="primary">Tiltás mentése</button>
    </form>
</details>
