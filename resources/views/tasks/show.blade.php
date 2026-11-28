@extends('layouts.admin.template')

@section('title', 'Détails de la tâche')

@section('content')

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Détails de la tâche</h2>

        <a href="{{ route('tasks.index') }}" class="btn btn-secondary">
            Retour Ã  la liste
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header">
            <h5 class="mb-0">Informations générales</h5>
        </div>

        <div class="card-body">

            <h4>{{ $task->title }}</h4>
            <hr>

            <p>
                <strong>Description :</strong><br>
                {{ $task->description ?: 'Aucune description' }}
            </p>

            <p>
                <strong>Projet :</strong>
                {{ $task->project?->name ?? 'Aucun projet' }}
            </p>

            <p>
                <strong>Responsable :</strong>
                {{ $task->assignee?->name ?? 'Non assignÃ©e' }}
            </p>

            <p>
                <strong>Créée par :</strong>
                {{ $task->creator?->name ?? 'Utilisateur inconnu' }}
            </p>

            <p>
                <strong>PrioritÃ© :</strong>
                {{ \App\Enums\TaskPriority::tryFrom($task->priority)?->label() ?? $task->priority }}
            </p>

            <p>
                <strong>Date limite :</strong>
                {{ $task->due_date?->format('d/m/Y') ?? 'Non définie' }}
            </p>

            <p>
                <strong>Statut :</strong>

                @switch($task->status)
                    @case('todo')
                        <span class="badge bg-secondary">À faire</span>
                        @break

                    @case('in_progress')
                        <span class="badge bg-primary">En cours</span>
                        @break

                    @case('blocked')
                        <span class="badge bg-danger">BloquÃ©e</span>
                        @break

                    @case('done')
                        <span class="badge bg-success">TerminÃ©e</span>
                        @break

                    @default
                        <span class="badge bg-secondary">
                            {{ $task->status }}
                        </span>
                @endswitch
            </p>

            @if($task->status === 'blocked')
                <div class="alert alert-danger mt-3">
                    <strong>Raison du blocage :</strong>
                    <p class="mb-0">
                        {{ $task->blocked_reason ?: 'Aucune justification enregistrÃ©e.' }}
                    </p>
                </div>
            @endif

        </div>
    </div>

    @can('updateStatus', $task)
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0">Modifier le statut</h5>
            </div>

            <div class="card-body">
                <form action="{{ route('tasks.status.update', $task) }}" method="POST">
                    @csrf
                    @method('PATCH')

                    <div class="row g-3">
                        <x-form.select
                            field="status"
                            label="Nouveau statut"
                            :options="collect(\App\Enums\TaskStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all()"
                            :selected="old('status', $task->status instanceof \BackedEnum ? $task->status->value : $task->status)"
                            :required="true"
                            col="12"
                        />

                        <div class="col-12" id="blockedReasonContainer">
                            <x-form.textarea
                                field="blocked_reason"
                                label="Justification du blocage"
                                :value="old('blocked_reason', $task->blocked_reason)"
                                :rows="4"
                                maxlength="5000"
                                placeholder="Expliquez pourquoi cette tâche est bloquée..."
                                help="Obligatoire lorsque le statut est « Bloquée »."
                            />
                        </div>

                        <div class="col-12">
                            <x-form.submit label="Enregistrer le statut" />
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endcan
    @can('update', $task)
        <a href="{{ route('tasks.edit', $task) }}" class="btn btn-warning mb-3">
            Modifier la tÃ¢che
        </a>
    @endcan

    @can('delete', $task)
        <form action="{{ route('tasks.destroy', $task) }}"
            method="POST"
            class="d-inline"
            onsubmit="return confirm('Voulez-vous vraiment supprimer cette tÃ¢che ?')">

            @csrf
            @method('DELETE')

            <button type="submit" class="btn btn-danger mb-3">
                Supprimer la tÃ¢che
            </button>
        </form>
    @endcan

    <div id="task-issues" class="card shadow-sm mt-4 mb-4">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <h5 class="mb-0">Signalements</h5>
        </div>

        <div class="card-body">
            @if($task->issues->isNotEmpty())
                <div class="d-flex flex-column gap-3">
                    @foreach($task->issues as $issue)
                        @php
                            $issueStatus = $issue->status instanceof \BackedEnum ? $issue->status->value : $issue->status;
                            $isOpenIssue = in_array($issueStatus, \App\Enums\IssueStatus::openValues(), true);
                        @endphp
                        <div class="border rounded p-3">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div class="fw-semibold">{{ $issue->reporter?->name ?? 'Utilisateur inconnu' }}</div>
                                @if($isOpenIssue)
                                    <span class="badge bg-danger">Ouvert</span>
                                @else
                                    <span class="badge bg-success">Résolu</span>
                                @endif
                            </div>
                            <p class="mb-2">{{ $issue->description ?: 'Aucune description' }}</p>
                            <div class="small text-body-secondary">
                                Signalé le {{ $issue->created_at?->format('d/m/Y H:i') ?? '—' }}
                                @if(!$isOpenIssue)
                                    · Résolu par {{ $issue->resolver?->name ?? 'Utilisateur inconnu' }}
                                    le {{ $issue->resolved_at?->format('d/m/Y H:i') ?? '—' }}
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <x-ui.empty-state
                    icon="bi-check-circle"
                    title="Aucun signalement"
                    text="Les signalements liés à cette tâche apparaîtront ici."
                />
            @endif
        </div>
    </div>

    <div id="task-comments" class="card shadow-sm mt-4 mb-4">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-chat-left-text" aria-hidden="true"></i>
            <h5 class="mb-0">Commentaires ({{ $task->comments->count() }})</h5>
        </div>

        <div class="card-body">
            @if($task->comments->isNotEmpty())
                <div class="d-flex flex-column gap-3 mb-4">
                    @foreach($task->comments->sortBy('created_at') as $comment)
                        <div class="border rounded p-3">
                            <div class="d-flex justify-content-between align-items-start gap-3">
                                <div class="d-flex align-items-start gap-2">
                                    <x-ui.avatar :user="$comment->user" size="sm" />
                                    <div>
                                        <div class="fw-semibold">{{ $comment->user?->name ?? 'Utilisateur supprimé' }}</div>
                                        <div class="small text-body-secondary">{{ $comment->created_at?->format('d/m/Y H:i') }}</div>
                                    </div>
                                </div>

                                @can('delete', $comment)
                                    <div>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal"
                                            data-bs-target="#deleteCommentModal{{ $comment->id }}"
                                        >
                                            Supprimer
                                        </button>
                                        <x-ui.modal
                                            :id="'deleteCommentModal'.$comment->id"
                                            title="Supprimer le commentaire"
                                            description="Voulez-vous vraiment supprimer ce commentaire ?"
                                            :form-action="route('comments.destroy', $comment)"
                                            method="DELETE"
                                            confirm-label="Supprimer"
                                            confirm-variant="danger"
                                        />
                                    </div>
                                @endcan
                            </div>

                            <p class="mb-0 mt-3">{!! nl2br(e($comment->body)) !!}</p>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="mb-4">
                    <x-ui.empty-state
                        icon="bi-chat-left-text"
                        title="Aucun commentaire pour le moment"
                        text="Les commentaires de cette tâche apparaîtront ici."
                    />
                </div>
            @endif

            @can('create', [\App\Models\Comment::class, $task])
                <form action="{{ route('comments.store', $task) }}" method="POST">
                    @csrf

                    <x-form.textarea
                        field="body"
                        label="Ajouter un commentaire"
                        :value="old('body')"
                        :rows="4"
                        :required="true"
                        maxlength="1000"
                        placeholder="Écrivez votre commentaire..."
                        col="12"
                    />

                    <x-form.submit label="Publier le commentaire" />
                </form>
            @endcan
        </div>
    </div>

    <div id="task-history" class="card shadow-sm mt-4 mb-4">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-clock-history" aria-hidden="true"></i>
            <h5 class="mb-0">Historique de la tâche</h5>
        </div>

        <div class="card-body">
            @if($task->histories->isNotEmpty())
                <ol class="list-unstyled mb-0">
                    @foreach($task->histories as $history)
                        @php($historyChanges = $history->changes())

                        <li class="position-relative ps-4 pb-4 border-start border-2 border-primary-subtle">
                            <span
                                class="position-absolute top-0 start-0 translate-middle p-2 bg-primary border border-2 border-body rounded-circle"
                                aria-hidden="true"
                            ></span>

                            <div class="fw-semibold">
                                {{ $history->user?->name ?? 'Système' }}
                                {{ $history->actionLabel() }}
                            </div>

                            <div class="text-body-secondary small mt-1">
                                <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>
                                {{ $history->created_at?->format('d/m/Y H:i') }}
                            </div>

                            @if($historyChanges !== [])
                                <div class="mt-2 d-flex flex-wrap gap-2">
                                    @foreach($historyChanges as [$label, $oldValue, $newValue])
                                        <span class="badge text-bg-secondary fw-normal">
                                            {{ $label }} :
                                            @if($history->action === 'created' || $oldValue === null)
                                                {{ $newValue }}
                                            @else
                                                {{ $oldValue }}
                                                <i class="bi bi-arrow-right mx-1" aria-hidden="true"></i>
                                                {{ $newValue }}
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @else
                <x-ui.empty-state
                    icon="bi-clock-history"
                    title="Aucun historique pour le moment"
                    text="Les Ã©vÃ©nements de cette tÃ¢che apparaÃ®tront ici."
                />
            @endif
        </div>
    </div>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {

        const status = document.getElementById('status');
        const reasonContainer = document.getElementById('blockedReasonContainer');
        const reasonField = document.getElementById('blocked_reason');

        function toggleBlockedReason() {
            if (!status || !reasonContainer || !reasonField) {
                return;
            }

            const isBlocked = status.value === 'blocked';

            reasonContainer.style.display = isBlocked ? 'block' : 'none';
            reasonField.required = isBlocked;
        }

        if (status) {
            status.addEventListener('change', toggleBlockedReason);
            toggleBlockedReason();
        }

    });
</script>

@endsection
