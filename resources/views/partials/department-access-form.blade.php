<form class="fields" method="post" action="{{ route('departments.users', $department->id) }}">@csrf @method('PUT')
    <input type="hidden" name="from_department" value="1">
    @if($membership)
        <input type="hidden" name="user_id" value="{{ $membership->user_id }}">
    @else
        <label>Felhasználó <select name="user_id" required>
            <option value="">Válassz felhasználót</option>
            @foreach($availableUsers as $user)
                <option value="{{ $user->id }}" @selected(old('user_id') == $user->id)>{{ $user->name }} · {{ $user->email }}</option>
            @endforeach
        </select></label>
    @endif
    <label>Szerepkör <select name="role" required>
        <option value="">Válassz szerepkört</option>
        @foreach($roles as $key => $role)<option value="{{ $key }}" @selected(old('role', $membership->role ?? '') === $key)>{{ $role }}</option>@endforeach
        @if($membership)<option value="revoke" @selected(old('role') === 'revoke')>Hozzáférés visszavonása</option>@endif
    </select></label>
    <div class="admin-form-actions">
        <button class="primary">Hozzáférés mentése</button>
        <a class="button" href="{{ route('departments.admin') }}#osztaly-{{ $department->id }}">Mégse</a>
    </div>
</form>
