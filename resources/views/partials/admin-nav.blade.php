<div class="admin-heading"><h1>Adminisztráció</h1></div>
<nav class="tabs admin-tabs" aria-label="Adminisztrációs menü">
    @foreach(['departments.admin' => 'Osztályok', 'admin.users' => 'Felhasználók', 'admin.roles' => 'Szerepkörök'] as $name => $label)
        <a href="{{ route($name) }}" @if(request()->routeIs($name, $name.'.*')) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
