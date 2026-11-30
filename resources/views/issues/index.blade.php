@extends('layouts.admin.template')

@section('title', 'Signalements')

@section('content')
    <div class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <h1 class="h3 fw-bold mb-1">Signalements</h1>
            <p class="text-secondary mb-0">
                Suivez les signalements liés aux tâches bloquées.
            </p>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('issues.index', ['status' => 'open']) }}"
                class="btn {{ ($status ?? 'open') === 'open' ? 'btn-primary' : 'btn-outline-primary' }}">
                Ouverts
            </a>
            <a href="{{ route('issues.index', ['status' => 'resolved']) }}"
                class="btn {{ ($status ?? 'open') === 'resolved' ? 'btn-primary' : 'btn-outline-primary' }}">
                Résolus
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-body-tertiary py-3">
            <h2 class="h5 fw-bold mb-0">
                {{ ($status ?? 'open') === 'resolved' ? 'Signalements résolus' : 'Signalements ouverts' }}
                <span class="badge text-bg-warning ms-2">{{ $issues->total() }}</span>
            </h2>
        </div>

        <div class="card-body p-0">
            @if ($issues->isEmpty())
                <div class="p-4">
                    <x-ui.empty-state
                        icon="bi-check-circle"
                        :title="($status ?? 'open') === 'resolved' ? 'Aucun signalement résolu' : 'Aucun signalement ouvert'"
                        :text="($status ?? 'open') === 'resolved'
                            ? 'Les signalements résolus apparaîtront ici.'
                            : 'Il n\'y a actuellement aucun signalement à traiter.'"
                    />
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="ps-3">Tâche</th>
                                <th>Projet</th>
                                <th>Auteur</th>
                                <th>Description</th>
                                <th>Statut</th>
                                <th>Date</th>
                                <th class="pe-3 text-end">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($issues as $issue)
                                @php
                                    $isOpen = in_array(
                                        $issue->status instanceof \BackedEnum ? $issue->status->value : $issue->status,
                                        \App\Enums\IssueStatus::openValues(),
                                        true
                                    );
                                @endphp
                                <tr>
                                    <td class="ps-3 fw-semibold">
                                        @if ($issue->task)
                                            <a href="{{ route('tasks.show', $issue->task) }}#task-issues">
                                                {{ $issue->task->title }}
                                            </a>
                                        @else
                                            Tâche supprimée
                                        @endif
                                    </td>
                                    <td>{{ $issue->task?->project?->name ?? '—' }}</td>
                                    <td>{{ $issue->reporter?->name ?? 'Utilisateur inconnu' }}</td>
                                    <td>{{ \Illuminate\Support\Str::limit($issue->description ?? '—', 80) }}</td>
                                    <td>
                                        @if ($isOpen)
                                            <span class="badge bg-danger">Ouvert</span>
                                        @else
                                            <span class="badge bg-success">Résolu</span>
                                        @endif
                                    </td>
                                    <td>{{ $issue->created_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="pe-3 text-end">
                                        @can('resolve', $issue)
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-success"
                                                data-bs-toggle="modal"
                                                data-bs-target="#resolveIssueModal{{ $issue->id }}"
                                            >
                                                Marquer comme résolu
                                            </button>
                                            <x-ui.modal
                                                :id="'resolveIssueModal'.$issue->id"
                                                title="Résoudre le signalement"
                                                :description="'Confirmer la résolution du signalement pour la tâche « '.e($issue->task?->title ?? 'Tâche supprimée').' » ?'"
                                                :form-action="route('issues.resolve', $issue)"
                                                method="PATCH"
                                                confirm-label="Résoudre"
                                                confirm-variant="success"
                                            />
                                        @else
                                            <span class="text-secondary">—</span>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($issues->hasPages())
            <div class="card-footer bg-body-tertiary">
                {{ $issues->links() }}
            </div>
        @endif
    </div>
@endsection