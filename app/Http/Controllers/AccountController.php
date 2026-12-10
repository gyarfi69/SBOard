<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController
{
    public function profile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'current_password' => [Rule::requiredIf($request->input('email') !== $user->email), 'nullable', 'current_password'],
        ]);
        try {
            $user->update(['name' => $data['name'], 'email' => $data['email']]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Ez az e-mail-cím már használatban van.']);
        }

        return redirect()->route('account')->with('status', 'Fiókadatok mentve.');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|string|min:12|max:72|confirmed',
        ]);
        $request->user()->update(['password' => $data['password']]);
        $request->session()->regenerate();

        return redirect()->route('account')->with('status', 'Jelszó módosítva.');
    }
}
