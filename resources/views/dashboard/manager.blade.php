@extends('layouts.admin.template')

@section('title', 'Tableau de bord')

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css" rel="stylesheet">
@endpush

@section('content')
    @php
        $period = $period ?? 30;
        $completionRate = $indicators['completion_rate'];
        $onTimeRate = $indicators['on_time_rate'];
        $avgDays = $indicators['average_completion_days'];
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Tableau de bord Manager</h1>
            <p class="text-secondary mb-0">{{ now()->locale('fr')->isoFormat('dddd D MMMM YYYY') }} — connecté en tant que {{ auth()->user()->name }}</p>
        </div>
        <div class="btn-group" role="group" aria-label="Filtre de période">
            @foreach ([7, 30, 90] as $p)
                <a href="{{ route('manager.dashboard', ['period' => $p]) }}"
                    class="btn {{ (int) $period === $p ? 'btn-primary' : 'btn-outline-primary' }}">{{ $p }} jours</a>
            @endforeach
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('projects.index') }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Projets actifs" :value="$counts['activeProjects']" icon="bi-folder2-open" color="primary" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['overdue' => 1]) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Tâches en retard" :value="$counts['overdueTasks']" icon="bi-clock-history" color="danger" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['status' => 'blocked']) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Tâches bloquées" :value="$counts['blockedTasks']" icon="bi-slash-circle" color="danger" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('issues.index') }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Signalements ouverts" :value="$counts['openIssues']" icon="bi-exclamation-circle" color="warning" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('requests.index', ['tab' => 'received']) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Demandes à traiter" :value="$counts['openRequests']" icon="bi-chat-left-text" color="warning" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['status' => 'done']) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Terminées (période)" :value="$counts['completedInPeriod']" icon="bi-check2-circle" color="success" />
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Taux de réalisation</h2></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Terminées / total</span>
                        <strong>{{ $completionRate !== null ? $completionRate.' %' : '—' }}</strong>
                    </div>
                    <div class="progress" style="height: 10px;" aria-label="Taux de réalisation">
                        <div class="progress-bar bg-success" style="width: {{ $completionRate ?? 0 }}%"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Taux de respect des délais</h2></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Terminées dans les délais</span>
                        <strong>{{ $onTimeRate !== null ? $onTimeRate.' %' : '—' }}</strong>
                    </div>
                    <div class="progress" style="height: 10px;" aria-label="Taux de respect des délais">
                        <div class="progress-bar bg-info" style="width: {{ $onTimeRate ?? 0 }}%"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Délai moyen de réalisation</h2></div>
                <div class="card-body d-flex align-items-center">
                    <div>
                        <div class="display-6 fw-bold mb-1">{{ $avgDays !== null ? $avgDays : '—' }}</div>
                        <div class="text-secondary">jours en moyenne</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4 teamo-dash-card">
        <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Avancement par projet</h2></div>
        <div class="card-body">
            @forelse ($projectProgress as $project)
                <div class="mb-3">
                    <div class="d-flex justify-content-between mb-1 gap-2">
                        <strong class="text-truncate">{{ $project['name'] }}</strong>
                        <span class="text-secondary small text-nowrap">{{ $project['completed'] }} / {{ $project['total'] }} tâches ({{ $project['percentage'] }} %)</span>
                    </div>
                    <div class="progress" style="height: 10px;" aria-label="Avancement {{ $project['name'] }}">
                        <div class="progress-bar bg-success" style="width: {{ $project['percentage'] }}%"></div>
                    </div>
                </div>
            @empty
                <x-ui.empty-state icon="bi-folder2-open" title="Aucun projet" text="Vos projets apparaîtront ici." />
            @endforelse
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tâches par statut</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="managerStatusChart"></canvas></div>
                    <div id="managerStatusChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tâches non terminées par priorité</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="managerPriorityChart"></canvas></div>
                    <div id="managerPriorityChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tâches terminées par jour</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="managerCompletionChart"></canvas></div>
                    <div id="managerCompletionChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Charge par employé</h2></div>
                <div class="card-body">
                    @if (empty($employeeWorkload))
                        <x-ui.empty-state icon="bi-people" title="Aucune charge" text="Aucun employé actif avec des tâches dans vos projets." />
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th>Employé</th><th class="text-end">Actives</th><th class="text-end">En retard</th><th class="text-end">Bloquées</th></tr></thead>
                                <tbody>
                                    @foreach ($employeeWorkload as $employee)
                                        <tr>
                                            <td><div class="fw-semibold">{{ $employee['name'] }}</div><div class="small text-secondary">{{ $employee['email'] }}</div></td>
                                            <td class="text-end">{{ $employee['active'] }}</td>
                                            <td class="text-end {{ $employee['overdue'] > 0 ? 'text-danger fw-semibold' : '' }}">{{ $employee['overdue'] }}</td>
                                            <td class="text-end {{ $employee['blocked'] > 0 ? 'text-warning fw-semibold' : '' }}">{{ $employee['blocked'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Calendrier des échéances</h2></div>
                <div class="card-body">
                    <div id="managerCalendar" class="teamo-dash-calendar" aria-label="Calendrier des échéances"></div>
                    <div id="managerCalendarFallback" class="text-secondary small d-none">Calendrier indisponible.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Signalements ouverts</h2></div>
                <div class="card-body">
                    @forelse ($openIssuesList as $issue)
                        <div class="d-flex justify-content-between align-items-start border-bottom py-2 gap-2">
                            <div>
                                @if ($issue['task_url'])
                                    <a href="{{ $issue['task_url'] }}" class="fw-semibold text-decoration-none">{{ $issue['task_title'] }}</a>
                                @else
                                    <span class="fw-semibold">{{ $issue['task_title'] }}</span>
                                @endif
                                <div class="small text-secondary">{{ $issue['employee'] }}</div>
                            </div>
                            <span class="small text-secondary text-nowrap">{{ $issue['age'] }}</span>
                        </div>
                    @empty
                        <x-ui.empty-state icon="bi-check2-circle" title="Aucun signalement ouvert" text="Les signalements ouverts de vos projets apparaîtront ici." />
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Demandes à traiter</h2></div>
                <div class="card-body">
                    @forelse ($pendingRequests as $request)
                        <div class="d-flex justify-content-between align-items-start border-bottom py-2 gap-2">
                            <div>
                                <a href="{{ $request['url'] }}" class="fw-semibold text-decoration-none">{{ $request['subject'] }}</a>
                                <div class="small text-secondary">{{ $request['sender'] }}</div>
                            </div>
                            <span class="small text-secondary text-nowrap">{{ $request['age'] }}</span>
                        </div>
                    @empty
                        <x-ui.empty-state icon="bi-chat-left-text" title="Aucune demande à traiter" text="Les demandes ouvertes dont vous êtes destinataire apparaîtront ici." />
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm teamo-dash-card">
        <div class="card-body d-flex flex-wrap gap-2">
            @if (Route::has('projects.create'))
                <a href="{{ route('projects.create') }}" class="btn btn-primary">Nouveau projet</a>
            @endif
            @if (Route::has('tasks.create'))
                <a href="{{ route('tasks.create') }}" class="btn btn-outline-primary">Nouvelle tâche</a>
            @endif
            @if (Route::has('issues.index'))
                <a href="{{ route('issues.index') }}" class="btn btn-outline-warning">Signalements</a>
            @endif
            @if (Route::has('requests.index'))
                <a href="{{ route('requests.index', ['tab' => 'received']) }}" class="btn btn-outline-secondary">Demandes</a>
            @endif
        </div>
    </div>

    <div id="managerDashboardData" class="d-none"
        data-status='@json($statusDistribution)'
        data-priority='@json($priorityDistribution)'
        data-completed='@json($completedByDay)'
        data-calendar-url="{{ route('manager.dashboard.calendar') }}">
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
    <script nonce="{{ $cspNonce ?? '' }}">
        document.addEventListener('DOMContentLoaded', function () {
            var dataEl = document.getElementById('managerDashboardData');
            if (!dataEl || !window.TeamoDashboard) return;
            var D = window.TeamoDashboard;
            var status = JSON.parse(dataEl.dataset.status || '{}');
            var priority = JSON.parse(dataEl.dataset.priority || '{}');
            var completed = JSON.parse(dataEl.dataset.completed || '[]');
            D.donut('managerStatusChart', ['À faire', 'En cours', 'Bloquée', 'Terminée'], [status.todo || 0, status.in_progress || 0, status.blocked || 0, status.done || 0], ['#6c757d', '#0d6efd', '#dc3545', '#198754'], 'managerStatusChartFallback');
            D.bars('managerPriorityChart', ['Basse', 'Moyenne', 'Haute', 'Urgente'], [priority.low || 0, priority.medium || 0, priority.high || 0, priority.urgent || 0], '#0ea5e9', 'managerPriorityChartFallback');
            D.line('managerCompletionChart', completed.map(function (i) { return i.label; }), completed.map(function (i) { return i.total; }), 'Tâches terminées', '#198754', 'managerCompletionChartFallback');
            D.calendar('managerCalendar', dataEl.dataset.calendarUrl, 'managerCalendarFallback');
        });
    </script>
@endpush
