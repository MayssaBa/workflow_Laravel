@extends('layouts.admin.template')

@section('title', 'Notifications')

@section('content')
    <div class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <h1 class="h3 fw-bold mb-1">Notifications</h1>
            <p class="text-secondary mb-0">Consultez vos dernières notifications.</p>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('notifications.index', ['filter' => 'all']) }}"
                class="btn {{ ($filter ?? 'all') === 'all' ? 'btn-primary' : 'btn-outline-primary' }}">
                Toutes
            </a>
            <a href="{{ route('notifications.index', ['filter' => 'unread']) }}"
                class="btn {{ ($filter ?? 'all') === 'unread' ? 'btn-primary' : 'btn-outline-primary' }}">
                Non lues
            </a>
            @if (($unreadNotificationsCount ?? 0) > 0)
                <form action="{{ route('notifications.readAll') }}" method="POST" class="m-0">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-outline-secondary">Tout marquer comme lu</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-body-tertiary py-3">
            <h2 class="h5 fw-bold mb-0">
                {{ ($filter ?? 'all') === 'unread' ? 'Notifications non lues' : 'Toutes les notifications' }}
                <span class="badge text-bg-secondary ms-2">{{ $notifications->total() }}</span>
            </h2>
        </div>

        <div class="card-body p-0">
            @if ($notifications->isEmpty())
                <div class="p-4">
                    <x-ui.empty-state
                        icon="bi-bell"
                        title="Aucune notification"
                        text="Vous n’avez aucune notification pour le moment."
                    />
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($notifications as $notification)
                        @php
                            $data = is_array($notification->data) ? $notification->data : [];
                            $message = $data['message'] ?? $data['title'] ?? 'Nouvelle notification';
                            $type = $data['type'] ?? 'notification';
                            $typeLabel = match ($type) {
                                'task_assigned' => 'Tâche assignée',
                                'task_updated' => 'Tâche modifiée',
                                'task_blocked' => 'Tâche bloquée',
                                'request_replied' => 'Réponse demande',
                                default => 'Notification',
                            };
                        @endphp
                        <div class="list-group-item py-3">
                            <div class="d-flex justify-content-between align-items-start gap-3">
                                <div class="flex-grow-1">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="badge text-bg-light border">{{ $typeLabel }}</span>
                                        @if (is_null($notification->read_at))
                                            <span class="badge text-bg-primary">Non lue</span>
                                        @endif
                                    </div>
                                    <form action="{{ route('notifications.read', $notification->id) }}" method="POST"
                                        class="m-0">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                            class="btn btn-link p-0 text-start text-decoration-none text-reset {{ $notification->read_at ? '' : 'fw-semibold' }}">
                                            {{ $message }}
                                        </button>
                                    </form>
                                    <div class="small text-body-secondary mt-1">
                                        {{ $notification->created_at?->locale('fr')->diffForHumans() ?? '—' }}
                                    </div>
                                </div>

                                <form action="{{ route('notifications.destroy', $notification->id) }}" method="POST"
                                    onsubmit="return confirm('Voulez-vous vraiment supprimer cette notification ?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($notifications->hasPages())
            <div class="card-footer bg-body-tertiary">
                {{ $notifications->links() }}
            </div>
        @endif
    </div>
@endsection
