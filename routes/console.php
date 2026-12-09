<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('sboard:superadmin {email}', function (): int {
    $user = User::where('email', $this->argument('email'))->first();
    if (! $user) {
        $this->error('A megadott e-mailhez nem tartozik felhasználó.');
        return 1;
    }
    DB::table('users')->where('id', $user->id)->update(['is_superadmin' => true]);
    $this->info('Superadmin jogosultság beállítva.');
    return 0;
});

Artisan::command('sboard:user', function (): int {
    $name = $this->ask('Név');
    $email = $this->ask('E-mail');
    $password = $this->secret('Jelszó (legalább 12 karakter)');

    if (! $name || strlen($name) > 120 || ! filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 190 || strlen($password ?? '') < 12 || strlen($password) > 72
        || User::where('email', $email)->exists()) {
        $this->error('Érvénytelen adatok vagy már létező e-mail.');
        return 1;
    }

    User::create(compact('name', 'email', 'password'));
    $this->info('Tervezői fiók létrehozva.');
    return 0;
});
