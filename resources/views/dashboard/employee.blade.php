@extends('layouts.admin.template')

@section('title', 'Tableau de bord')

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css" rel="stylesheet">
@endpush

@section('content')
    @php
        $period = $period ?? 30;
        $rates = [
            'completion' => $productivity['completion_rate'],
            'onTime' => $productivity['on_time_rate'],
        ];
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Tableau de bord</h1>
            <p class="text-secondary mb-0">{{ now()->locale('fr')->isoFormat('dddd D MMMM YYYY') }} — connecté en tant que {{ auth()->user()->name }}</p>
        </div>
        <div class="btn-group" role="group" aria-label="Filtre de période">
            @foreach ([7, 30, 90] as $p)
                <a href="{{ route('employee.dashboard', ['period' => $p]) }}"
                    class="btn {{ (int) $period === $p ? 'btn-primary' : 'btn-outline-primary' }}">{{ $p }} jours</a>
            @endforeach
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['status' => 'todo']) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="À faire" :value="$counts['todo']" icon="bi-list-task" color="secondary" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['status' => 'in_progress']) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="En cours" :value="$counts['in_progress']" icon="bi-play-circle" color="primary" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['status' => 'blocked']) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Bloquées" :value="$counts['blocked']" icon="bi-slash-circle" color="danger" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['overdue' => 1]) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="En retard" :value="$counts['overdue']" icon="bi-clock-history" color="danger" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('tasks.index', ['status' => 'done']) }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Terminées" :value="$counts['done']" icon="bi-check2-circle" color="success" />
            </a>
        </div>
        <div class="col-sm-6 col-xl-4 col-xxl-2">
            <a href="{{ route('projects.index') }}" class="text-decoration-none text-reset d-block">
                <x-stat-card title="Mes projets" :value="$counts['projects']" icon="bi-folder2-open" color="info" />
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Taux de réalisation</h2></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Tâches terminées / assignées</span>
                        <strong>{{ $rates['completion'] !== null ? $rates['completion'].' %' : '—' }}</strong>
                    </div>
                    <div class="progress" style="height: 10px;" aria-label="Taux de réalisation">
                        <div class="progress-bar bg-success" style="width: {{ $rates['completion'] ?? 0 }}%"></div>
                    </div>
                    <p class="small text-secondary mt-2 mb-0">{{ $productivity['completed'] }} tâche(s) terminée(s) sur la période.</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Taux de respect des délais</h2></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary">Terminées dans les délais</span>
                        <strong>{{ $rates['onTime'] !== null ? $rates['onTime'].' %' : '—' }}</strong>
                    </div>
                    <div class="progress" style="height: 10px;" aria-label="Taux de respect des délais">
                        <div class="progress-bar bg-info" style="width: {{ $rates['onTime'] ?? 0 }}%"></div>
                    </div>
                    <p class="small text-secondary mt-2 mb-0">Calculé sur les tâches terminées avec date limite.</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Délai moyen de réalisation</h2></div>
                <div class="card-body d-flex align-items-center">
                    <div>
                        <div class="display-6 fw-bold mb-1">{{ $productivity['average_completion_days'] !== null ? $productivity['average_completion_days'] : '—' }}</div>
                        <div class="text-secondary">jours en moyenne (création → terminaison)</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Répartition par statut</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="employeeStatusChart" aria-label="Répartition des tâches par statut"></canvas></div>
                    <div id="employeeStatusChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tâches non terminées par priorité</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="employeePriorityChart" aria-label="Répartition des tâches non terminées par priorité"></canvas></div>
                    <div id="employeePriorityChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tâches terminées par jour</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="employeeCompletionChart" aria-label="Tâches terminées par jour"></canvas></div>
                    <div id="employeeCompletionChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Charge par projet</h2></div>
                <div class="card-body">
                    @if (empty($projectWorkload))
                        <x-ui.empty-state icon="bi-folder2-open" title="Aucune charge en cours" text="Vos projets sans tâche active n’apparaissent pas ici." />
                    @else
                        <div class="teamo-dash-chart-wrap"><canvas id="employeeWorkloadChart" aria-label="Charge par projet"></canvas></div>
                        <div id="employeeWorkloadChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Calendrier des échéances</h2></div>
                <div class="card-body">
                    <div id="employeeCalendar" class="teamo-dash-calendar" aria-label="Calendrier des échéances"></div>
                    <div id="employeeCalendarFallback" class="text-secondary small d-none">Calendrier indisponible.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Prochaines échéances</h2></div>
                <div class="card-body">
                    @forelse ($upcomingDeadlines as $task)
                        @php
                            $isOverdue = $task->due_date?->isPast();
                            $priority = $task->priority instanceof \BackedEnum ? $task->priority->value : $task->priority;
                        @endphp
                        <div class="d-flex justify-content-between align-items-start border-bottom py-2 gap-2">
                            <div>
                                <a href="{{ route('tasks.show', $task) }}" class="fw-semibold text-decoration-none">{{ $task->title }}</a>
                                <div class="small text-secondary">{{ $task->project?->name ?? 'Projet' }}</div>
                            </div>
                            <div class="text-end">
                                <div class="small {{ $isOverdue ? 'text-danger fw-semibold' : 'text-secondary' }}">{{ $task->due_date?->format('d/m/Y') }}</div>
                                <span class="badge text-bg-light border">{{ \App\Enums\TaskPriority::tryFrom($priority)?->label() ?? $priority }}</span>
                            </div>
                        </div>
                    @empty
                        <x-ui.empty-state icon="bi-calendar-event" title="Aucune échéance proche" text="Les tâches à venir avec date limite apparaîtront ici." />
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Activité récente</h2></div>
                <div class="card-body">
                    @forelse ($recentActivity as $activity)
                        <div class="border-bottom py-2">
                            @if (!empty($activity['url']))
                                <a href="{{ $activity['url'] }}" class="text-decoration-none">{{ $activity['label'] }}</a>
                            @else
                                <span>{{ $activity['label'] }}</span>
                            @endif
                            <div class="small text-secondary">{{ \Illuminate\Support\Carbon::parse($activity['date'])->locale('fr')->diffForHumans() }}</div>
                        </div>
                    @empty
                        <x-ui.empty-state icon="bi-activity" title="Aucune activité récente" text="Vos notifications et événements de tâches apparaîtront ici." />
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm teamo-dash-card">
        <div class="card-body d-flex flex-wrap gap-2">
            <a href="{{ route('tasks.index') }}" class="btn btn-primary">Mes tâches</a>
            <a href="{{ route('projects.index') }}" class="btn btn-outline-primary">Mes projets</a>
            @if (Route::has('requests.create'))
                <a href="{{ route('requests.create') }}" class="btn btn-outline-secondary">Nouvelle demande</a>
            @endif
        </div>
    </div>

    <div id="employeeDashboardData" class="d-none"
        data-status='@json($statusDistribution)'
        data-priority='@json($priorityDistribution)'
        data-completed='@json($completedByDay)'
        data-workload='@json($projectWorkload)'
        data-calendar-url="{{ route('dashboard.calendar') }}">
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
@endpush
