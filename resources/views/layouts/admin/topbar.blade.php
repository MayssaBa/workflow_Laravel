@php
    $user = auth()->user();
    $role = $user->isAdmin() ? 'admin' : ($user->isManager() ? 'manager' : 'employee');
    $roleLabel = ['admin' => 'ADMIN', 'manager' => 'MANAGER', 'employee' => 'EMPLOYEE'][$role];
    $badgeClass = ['admin' => 'text-bg-primary', 'manager' => 'text-bg-info', 'employee' => 'text-bg-secondary'][$role];
@endphp

<header class="admin-topbar sticky-top">
    <div class="container-fluid d-flex align-items-center gap-3 px-3 px-lg-4">
        <button class="btn admin-topbar-menu d-lg-none" type="button" data-bs-toggle="offcanvas"
            data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="Ouvrir le menu">
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <h1 class="admin-topbar-title h6 mb-0 text-truncate">
            @yield('title', 'Tableau de bord')
        </h1>

        <div class="ms-auto d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm admin-topbar-action teamo-theme-toggle" data-teamo-theme-toggle
                aria-label="Activer le mode sombre" title="Activer le mode sombre" aria-pressed="false">
                <i class="bi bi-moon-stars" aria-hidden="true"></i>
            </button>

            <div class="dropdown">
                <button class="btn btn-sm admin-topbar-action position-relative dropdown-toggle" type="button"
                    data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                    <i class="bi bi-bell" aria-hidden="true"></i>
                    @if (($unreadNotificationsCount ?? 0) > 0)
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger">
                            {{ $unreadNotificationsCount > 9 ? '9+' : $unreadNotificationsCount }}
                        </span>
                    @endif
                </button>

                <div class="dropdown-menu dropdown-menu-end p-0" style="width: 22rem;">
                    <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">Notifications</span>
                        @if (($unreadNotificationsCount ?? 0) > 0)
                            <form action="{{ route('notifications.readAll') }}" method="POST" class="m-0">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Tout marquer comme lu</button>
                            </form>
                        @endif
                    </div>

                    <div class="list-group list-group-flush">
                        @forelse (($topbarNotifications ?? collect()) as $notification)
                            @php
                                $data = is_array($notification->data) ? $notification->data : [];
                                $message = $data['message'] ?? $data['title'] ?? 'Nouvelle notification';
                            @endphp
                            <form action="{{ route('notifications.read', $notification->id) }}" method="POST"
                                class="m-0">
                                @csrf
                                @method('PATCH')
                                <button type="submit"
                                    class="list-group-item list-group-item-action w-100 text-start border-0 {{ $notification->read_at ? '' : 'fw-semibold' }}">
                                    <div class="small">{{ \Illuminate\Support\Str::limit($message, 90) }}</div>
                                    <div class="text-body-secondary small">{{ $notification->created_at?->locale('fr')->diffForHumans() }}</div>
                                </button>
                            </form>
                        @empty
                            <div class="px-3 py-3 text-body-secondary small">Aucune notification</div>
                        @endforelse
                    </div>

                    <div class="px-3 py-2 border-top text-center">
                        <a href="{{ route('notifications.index') }}" class="small text-decoration-none">Voir toutes</a>
                    </div>
                </div>
            </div>

            <div class="dropdown">
                <button class="btn btn-sm admin-topbar-user dropdown-toggle d-flex align-items-center gap-2"
                    type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu de {{ $user->name }}">
                    <x-ui.avatar :user="$user" />
                    <span class="d-none d-lg-block text-start small">
                        <span class="d-block fw-semibold text-truncate">{{ $user->name }}</span>
                        <span class="badge {{ $badgeClass }}">{{ $roleLabel }}</span>
                    </span>
                </button>

                <ul class="dropdown-menu dropdown-menu-end">
                    <li>
                        <a class="dropdown-item" href="{{ route('profile.edit') }}">Mon profil</a>
                    </li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}" class="m-0">
                            @csrf
                            <button class="dropdown-item" type="submit">Déconnexion</button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</header>
