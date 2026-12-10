<fieldset class="positions-editor" data-positions-editor>
    <legend>Műszakhelyek</legend>
    <input type="hidden" name="edit_positions" value="1">
    <p class="muted">Minden helyre külön munkatárs szükséges. A kompetencia megadása opcionális.</p>
    <div data-position-rows>
        @foreach((array) $positionRows as $index => $position)
            @include('partials.shift-position-row')
        @endforeach
    </div>
    <button type="button" data-position-add hidden>Műszakhely hozzáadása</button>
    <template data-position-template>
        @include('partials.shift-position-row', ['index' => '__INDEX__', 'position' => []])
    </template>
</fieldset>
