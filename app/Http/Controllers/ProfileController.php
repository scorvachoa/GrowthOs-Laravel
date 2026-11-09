<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;

class ProfileController extends Controller
{
    public function edit()
    {
        $user = auth()->user();

        // Datos de solo lectura para la tarjeta de identidad del perfil.
        $user->loadMissing('workGroup:id,name,color');

        return Inertia::render(
            'Profile/Edit',
            [
                'user' => $user,
                'roles' => $user->getRoleNames()->values()->all(),
                'avatar' => $user->settings['avatar'] ?? null,
            ]
        );
    }

    public function destroy(Request $request)
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        Auth::logout();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    public function update(
        ProfileUpdateRequest $request
    ) {

        $user = $request->user();

        $user->name = $request->name;
        $user->email = $request->email;

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
        }

        if ($request->has('avatar')) {
            $settings = $user->settings ?? [];
            $settings['avatar'] = $request->input('avatar') ?: null;
            $user->settings = $settings;
        }

        $user->save();

        return redirect()
            ->route('profile.edit')
            ->with(
                'success',
                'Perfil actualizado correctamente.'
            );
    }
}
