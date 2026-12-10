@extends('layout')
@section('title', 'Műszaksablonok')
@section('content')
<div class="page-heading">
    <h1>Műszaksablonok</h1>
    <a class="button" data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'muszaksablonok') }}">A sablonok súgója</a>
</div>
<form class="toolbar" method="get" action="{{ route('shift-templates.preview') }}">
    <label>Tervezett hónap <input type="month" name="month" required value="{{ $month->format('Y-m') }}"></label>
    <button class="primary">Havi műszakigény előnézete</button>
</form>
<details class="panel" @if(old('template_form') === 'new') open @endif>
    <summary>Új műszaksablon</summary>
    @include('partials.shift-template-form', ['template' => null])
</details>
<div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Műszaksablonok táblázata">
    <table class="data-table template-table">
        <thead><tr>
            <th scope="col">Sablon</th><th scope="col">Ellátási hely</th><th scope="col">Idősáv</th>
            <th scope="col">Ismétlődés</th><th scope="col">Minimális létszám</th><th scope="col">Műszakhelyek</th><th scope="col">Állapot</th><th scope="col">Művelet</th>
        </tr></thead>
        <tbody>
        @forelse($templates as $template)
            @php
                $days = array_intersect_key(\App\Services\ShiftTemplateCalendar::WEEKDAYS, array_flip(json_decode($template->weekdays, true)));
                $editing = (string) $edit === (string) $template->id;
                $monthQuery = ['month' => $month->format('Y-m')];
            @endphp
            <tr class="template-row{{ $loop->odd ? ' template-row-alt' : '' }}">
                <th scope="row">{{ $template->label }}</th>
                <td>{{ $template->area }}</td>
                <td class="table-period">{{ $template->start_time }}–{{ $template->end_time }}
                    @if($template->end_time <= $template->start_time)<small class="muted">+1 nap</small>@endif
                </td>
                <td>{{ implode(', ', $days) }}</td>
                <td>{{ $template->doctor_minimum }} orvos · {{ $template->nurse_minimum }} szakdolgozó
                    @if($template->supervisor_required)<div><small class="muted">Kijelölt felügyelő szükséges</small></div>@endif
                </td>
                <td>
                    @forelse(\App\Services\ShiftPositions::read($template->required_positions) as $position)
                        <div>{{ $position['label'] }} <small>· {{ $position['count'] }} fő</small></div>
                    @empty
                        <span class="muted">Nincs megadva</span>
                    @endforelse
                </td>
                <td><span class="{{ $template->active ? 'covered' : 'muted' }}">{{ $template->active ? 'Aktív' : 'Inaktív' }}</span></td>
                <td>
                    <a class="button" aria-label="{{ ($editing ? 'Szerkesztés bezárása' : 'Szerkesztés').' – '.$template->label }}"
                        href="{{ route('shift-templates', $editing ? $monthQuery : $monthQuery + ['edit' => $template->id]) }}{{ $editing ? '' : '#sablon-szerkesztes' }}">
                        {{ $editing ? 'Bezárás' : 'Szerkesztés' }}
                    </a>
                </td>
            </tr>
            @if($editing)
                <tr class="template-editor-row"><td colspan="8">
                    <section id="sablon-szerkesztes" tabindex="-1" aria-labelledby="sablon-szerkesztes-cim">
                        <h2 id="sablon-szerkesztes-cim">{{ $template->label }} szerkesztése</h2>
                        @include('partials.shift-template-form')
                    </section>
                </td></tr>
            @endif
        @empty
            <tr><td class="table-empty" colspan="8">Még nincs műszaksablon. Add meg a hét azon napjait, amelyeken az igény ismétlődik.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
