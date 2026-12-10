<label>Szerepkör
    <select name="{{ $roleName }}">
        <option value="">Minden szerepkör</option>
        @foreach(\App\Services\StaffTablePage::ROLE_LABELS as $key => $title)
            <option value="{{ $key }}" @selected(($tablePage->getOptions()['query'][$roleName] ?? null) === $key)>{{ $title }}</option>
        @endforeach
    </select>
</label>
