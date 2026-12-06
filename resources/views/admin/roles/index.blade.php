@extends('layouts.admin.template')

@section('title', 'Gestion des rôles')

@section('content')
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Gestion des rôles</h1>
            <p class="text-secondary mb-0">
                Gérer les rôles des employés et des managers.
            </p>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success" role="alert">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger" role="alert">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body">
            <h2 class="h5 fw-semibold mb-3">Liste des utilisateurs</h2>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Email</th>
                            <th>Rôle actuel</th>
                            <th>Statut</th>
                            <th class="text-end">Modifier le rôle</th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <td class="fw-semibold">{{ $user->name }}</td>

                                <td>{{ $user->email }}</td>

                                <td>
                                    @if ($user->role === 'manager')
                                        <span class="badge text-bg-primary">Manager</span>
                                    @else
                                        <span class="badge text-bg-secondary">Employé</span>
                                    @endif
                                </td>

                                <td>
                                    @if ($user->is_active)
                                        <span class="badge text-bg-success">Actif</span>
                                    @else
                                        <span class="badge text-bg-danger">Désactivé</span>
                                    @endif
                                </td>

                                <td class="text-end">
                                    <form action="{{ route('admin.roles.update', $user) }}" method="POST"
                                        class="d-inline-flex align-items-center gap-2">

                                        @csrf
                                        @method('PATCH')

                                        <select name="role" class="form-select form-select-sm">
                                            <option value="employee" {{ $user->role === 'employee' ? 'selected' : '' }}>
                                                Employé
                                            </option>

                                            <option value="manager" {{ $user->role === 'manager' ? 'selected' : '' }}>
                                                Manager
                                            </option>
                                        </select>

                                        <button type="submit" class="btn btn-sm btn-primary">
                                            Enregistrer
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-4">
                                    Aucun employé ou manager trouvé.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="mt-4">
                    {{ $users->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection