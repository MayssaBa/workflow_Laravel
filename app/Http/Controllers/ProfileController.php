<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Requests\UpdatePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->safe()->only(['name', 'email', 'phone']);

        if ($user->email !== $validated['email']) {
            $user->email_verified_at = null;
        }

        if ($request->hasFile('avatar')) {
            $newPath = $request->file('avatar')->store('avatars', 'public');
            $oldPaths = array_values(array_unique(array_filter([
                $user->getRawOriginal('profile_photo_path'),
                $user->getRawOriginal('avatar_path'),
            ])));

            $user->forceFill(array_merge($validated, [
                'profile_photo_path' => $newPath,
                'avatar_path' => $newPath,
            ]))->save();

            foreach ($oldPaths as $oldPath) {
                if ($oldPath !== $newPath) {
                    Storage::disk('public')->delete($oldPath);
                }
            }

            return redirect()->route('profile.edit')
                ->with('success', 'Photo de profil et informations mises à jour.');
        }

        $user->fill($validated);
        $user->save();

        return redirect()->route('profile.edit')
            ->with('success', 'Profil mis à jour.');
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->validated()['password'],
        ]);

        $request->session()->regenerate();

        return redirect()->route('profile.edit')
            ->with('success', 'Mot de passe modifié.');
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();
        $paths = array_values(array_unique(array_filter([
            $user->getRawOriginal('profile_photo_path'),
            $user->getRawOriginal('avatar_path'),
        ])));

        foreach ($paths as $path) {
            Storage::disk('public')->delete($path);
        }

        $user->forceFill([
            'profile_photo_path' => null,
            'avatar_path' => null,
        ])->save();

        return redirect()->route('profile.edit')
            ->with('success', 'Photo de profil supprimée.');
    }

    public function destroy(DeleteAccountRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return back()->withErrors([
                'password' => "La suppression du compte administrateur n'est pas autorisée depuis le profil.",
            ], 'userDeletion');
        }

        $paths = array_values(array_unique(array_filter([
            $user->getRawOriginal('profile_photo_path'),
            $user->getRawOriginal('avatar_path'),
        ])));

        foreach ($paths as $path) {
            Storage::disk('public')->delete($path);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to('/');
    }
}
