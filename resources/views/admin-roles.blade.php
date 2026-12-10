@extends('layout')
@section('title', 'Szerepkörök · Adminisztráció')
@section('content')
@include('partials.admin-nav')
<div class="page-heading admin-section-heading">
    <h2>Szerepkörök és műveletek</h2>
    <a class="button primary" href="{{ route('admin.users') }}#tagsag">Szerepkör kiosztása</a>
</div>
<div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Szerepkörök műveletei">
    <table class="data-table admin-role-table">
        <thead><tr>
            <th scope="col">Művelet</th>
            <th scope="col">Szervezeti adminisztrátor</th>
            @foreach($roles as $role)<th scope="col">{{ $role }}</th>@endforeach
        </tr></thead>
        <tbody>
            @foreach([
                ['Osztályok és felhasználók létrehozása', 'Igen', '–', '–', '–', '–', '–'],
                ['Szerepkör kiosztása és visszavonása', 'Igen', '–', '–', '–', '–', '–'],
                ['Munkatárs osztálytagságának kezelése', 'Igen', '–', '–', '–', '–', '–'],
                ['Beosztás megtekintése', 'Minden osztály', 'Saját osztály', 'Saját osztály', 'Saját osztály', 'Saját osztály', 'Saját osztály'],
                ['Kiosztások és jogcímbontás szerkesztése', 'Minden osztály', 'Saját osztály', 'Saját osztály', '–', 'Orvosi csapat', 'Ápolói csapat'],
                ['Műszakok, sablonok, munkatársak és munkaidőkeretek szerkesztése', 'Minden osztály', 'Saját osztály', 'Saját osztály', '–', '–', '–'],
                ['Automatikus tervezés és tervezet mentése', 'Minden osztály', 'Saját osztály', 'Saját osztály', '–', 'Orvosi csapat', 'Ápolói csapat'],
                ['Párosítási szabályok és bizalmas vezetői indokok', 'Külön osztályvezetői tagsággal', 'Saját osztály', '–', '–', '–', '–'],
            ] as $operation)
                <tr><th scope="row">{{ $operation[0] }}</th>
                    @foreach(array_slice($operation, 1) as $permission)<td>{{ $permission }}</td>@endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
