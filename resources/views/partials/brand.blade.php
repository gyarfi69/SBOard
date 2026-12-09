@php
    $theme = auth()->user()?->theme ?? 'system';
    $login = $login ?? false;
    $light = $login ? 'sboard-logo-allo.svg' : 'sboard-logo.svg';
@endphp
<picture class="{{ $login ? 'login-logo' : 'header-logo' }}">
    <source media="print" srcset="{{ asset('brand/sboard-logo-egyszinu.svg') }}" width="249" height="72">
    @unless($login)
        <source media="(max-width: 360px)" srcset="{{ asset('brand/sboard-ikon.svg') }}" width="64" height="64">
    @endunless
    @if($theme === 'system')
        <source media="(prefers-color-scheme: dark)" srcset="{{ asset('brand/sboard-logo-inverz.svg') }}" width="249" height="72">
    @endif
    <img src="{{ asset('brand/'.($theme === 'dark' ? 'sboard-logo-inverz.svg' : $light)) }}"
        width="{{ $login && $theme !== 'dark' ? 142 : 249 }}"
        height="{{ $login && $theme !== 'dark' ? 152 : 72 }}" alt="SBOard">
</picture>
