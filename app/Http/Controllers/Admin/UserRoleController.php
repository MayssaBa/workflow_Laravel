<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UserRoleController extends Controller
{
    /**
     * Display employees and managers.
     */
    public function index()
    {
        Gate::authorize('viewAny', User::class);

        $users = User::whereIn('role', ['employee', 'manager'])
            ->orderBy('name')
            ->paginate(10);

        return view('admin.roles.index', compact('users'));
    }

    /**
     * Update a user's role.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        // Only employees and managers can be changed here.
        abort_unless(
            in_array($user->role, ['employee', 'manager'], true),
            404
        );

        // Prevent changing your own role.
        if ($request->user()->id === $user->id) {
            return back()->with('error', 'Vous ne pouvez pas modifier votre propre rôle.');
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(['employee', 'manager'])],
        ]);

        $user->update([
            'role' => $validated['role'],
        ]);

        return back()->with('success', 'Le rôle de l’utilisateur a été mis à jour.');
    }
}
