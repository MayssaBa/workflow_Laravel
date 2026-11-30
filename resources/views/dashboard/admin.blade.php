@extends('layouts.admin.template')

@section('title', 'Tableau de bord')

@section('content')
    @php
        $period = $period ?? 30;
        $counts = $counts ?? [];
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Tableau de bord Administrateur</h1>
            <p class="text-secondary mb-0">
                {{ now()->locale('fr')->isoFormat('dddd D MMMM YYYY') }} — connecté en tant que {{ auth()->user()->name }}
            </p>
        </div>
        <div class="btn-group" role="group" aria-label="Filtre de période">
            @foreach ([7, 30, 90] as $p)
                <a href="{{ route('admin.dashboard', ['period' => $p]) }}"
                    class="btn {{ (int) $period === $p ? 'btn-primary' : 'btn-outline-primary' }}">{{ $p }} jours</a>
            @endforeach
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3"><a href="{{ route('admin.employees.index') }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Employés actifs" :value="$counts['activeEmployees'] ?? 0" icon="bi-people" /></a></div>
        <div class="col-sm-6 col-xl-3"><a href="{{ route('admin.employees.index') }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Managers actifs" :value="$counts['activeManagers'] ?? 0" icon="bi-person-badge" color="primary" /></a></div>
        <div class="col-sm-6 col-xl-3"><a href="{{ route('admin.departments.index') }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Départements" :value="$counts['departments'] ?? 0" icon="bi-diagram-3" color="info" /></a></div>
        <div class="col-sm-6 col-xl-3"><a href="{{ route('admin.teams.index') }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Équipes" :value="$counts['teams'] ?? 0" icon="bi-person-workspace" color="success" /></a></div>
        <div class="col-sm-6 col-xl-3"><a href="{{ route('projects.index') }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Projets actifs" :value="$counts['activeProjects'] ?? 0" icon="bi-folder2-open" color="info" /></a></div>
        <div class="col-sm-6 col-xl-3"><a href="{{ route('tasks.index', ['overdue' => 1]) }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Tâches en retard" :value="$counts['overdueTasks'] ?? 0" icon="bi-clock-history" color="danger" /></a></div>
        <div class="col-sm-6 col-xl-3"><a href="{{ route('requests.index') }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Demandes ouvertes" :value="$counts['openRequests'] ?? 0" icon="bi-chat-left-text" color="warning" /></a></div>
        <div class="col-sm-6 col-xl-3"><a href="{{ route('issues.index') }}" class="text-decoration-none text-reset d-block"><x-stat-card title="Signalements ouverts" :value="$counts['openIssues'] ?? 0" icon="bi-exclamation-triangle" color="danger" /></a></div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Comptes par rôle</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="adminRoleChart" aria-label="Comptes par rôle"></canvas></div>
                    <div id="adminRoleChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tâches par statut</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="adminTaskStatusChart" aria-label="Tâches par statut"></canvas></div>
                    <div id="adminTaskStatusChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tâches terminées par jour</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="adminCompletionChart" aria-label="Tâches terminées par jour"></canvas></div>
                    <div id="adminCompletionChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Employés par département</h2></div>
                <div class="card-body">
                    @if (empty($employeesByDepartment))
                        <x-ui.empty-state icon="bi-diagram-3" title="Aucune donnée" text="Aucun département disponible." />
                    @else
                        <div class="teamo-dash-chart-wrap"><canvas id="adminDeptChart" aria-label="Employés par département"></canvas></div>
                        <div id="adminDeptChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Demandes par statut</h2></div>
                <div class="card-body">
                    <div class="teamo-dash-chart-wrap"><canvas id="adminRequestStatusChart" aria-label="Demandes par statut"></canvas></div>
                    <div id="adminRequestStatusChartFallback" class="text-secondary small d-none">Graphique indisponible.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4 teamo-dash-card">
        <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Tableau des managers</h2></div>
        <div class="card-body p-0">
            @if (empty($managerRows))
                <div class="p-4"><x-ui.empty-state icon="bi-person-badge" title="Aucun manager actif" text="Les managers actifs apparaîtront ici." /></div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th class="ps-3">Manager</th><th>Projets</th><th>Tâches</th><th>Taux réalisation</th><th>En retard</th><th>Signalements ouverts</th><th class="pe-3">Demandes en attente</th></tr></thead>
                        <tbody>
                            @foreach ($managerRows as $row)
                                <tr>
                                    <td class="ps-3 fw-semibold">{{ $row['name'] }}</td>
                                    <td>{{ $row['projects'] }}</td>
                                    <td>{{ $row['tasks'] }}</td>
                                    <td>{{ $row['completion_rate'] !== null ? $row['completion_rate'].' %' : '—' }}</td>
                                    <td>{{ $row['overdue'] }}</td>
                                    <td>{{ $row['open_issues'] }}</td>
                                    <td class="pe-3">{{ $row['pending_requests'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100 teamo-dash-card">
                <div class="card-header bg-body-tertiary py-3"><h2 class="h6 fw-bold mb-0">Alertes</h2></div>
                <div class="card-body">
                    @php
                        $alertItems = [
                            ['count' => $alerts['employees_without_team'] ?? 0, 'label' => 'employé(s) actif(s) sans équipe', 'route' => 'admin.employees.index'],
                            ['count' => $alerts['managers_without_project'] ?? 0, 'label' => 'manager(s) sans projet', 'route' => 'projects.index'],
                            ['count' => $alerts['projects_without_member'] ?? 0, 'label' => 'projet(s) sans membre', 'route' => 'projects.index'],
                            ['count' => $alerts['tasks_blocked_over_7_days'] ?? 0, 'label' => 'tâche(s) bloquée(s) depuis plus de 7 jours', 'route' => 'tasks.index'],
                        ];
                    @endphp
                    <div class="d-flex flex-column gap-2">
                        @foreach ($alertItems as $item)
                            <div class="d-flex justify-content-between align-items-center border rounded p-2">
                                <span><strong>{{ $item['count'] }}</strong> {{ $item['label'] }}</span>
                                @if ($item['count'] > 0 && Route::has($item['route']))
                                    <a href="{{ route($item['route']) }}" class="btn btn-sm btn-outline-primary">Voir</a>
                                @endif
                            </div>
                        @endforeach
                    </div>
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
                        <x-ui.empty-state icon="bi-activity" title="Aucune activité récente" text="Les événements récents apparaîtront ici." />
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div id="adminDashboardData" class="d-none"
        data-accounts='@json($accountsByRole)'
        data-tasks='@json($tasksByStatus)'
        data-completed='@json($completedByDay)'
        data-departments='@json($employeesByDepartment)'
        data-requests='@json(collect($requestsByStatus)->map(fn($r) => ["status" => $r->status instanceof \BackedEnum ? $r->status->value : $r->status, "total" => (int) $r->total])->values())'>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script nonce="{{ $cspNonce ?? '' }}">
        document.addEventListener('DOMContentLoaded', function () {
            const el = document.getElementById('adminDashboardData');
            if (!el || typeof Chart === 'undefined') return;
            function css(name, fb){ const v=getComputedStyle(document.documentElement).getPropertyValue(name).trim(); return v||fb; }
            function colors(){ return {text:css('--bs-body-color','#212529'),muted:css('--bs-secondary-color','#6c757d'),grid:css('--bs-border-color','#dee2e6'),primary:css('--bs-primary','#0d6efd'),success:css('--bs-success','#198754'),warning:css('--bs-warning','#ffc107'),danger:css('--bs-danger','#dc3545'),secondary:css('--bs-secondary','#6c757d'),info:css('--bs-info','#0dcaf0')}; }
            let accounts={}, tasks={}, completed=[], departments=[], requests=[];
            try{accounts=JSON.parse(el.dataset.accounts||'{}')}catch(e){}
            try{tasks=JSON.parse(el.dataset.tasks||'{}')}catch(e){}
            try{completed=JSON.parse(el.dataset.completed||'[]')}catch(e){}
            try{departments=JSON.parse(el.dataset.departments||'[]')}catch(e){}
            try{requests=JSON.parse(el.dataset.requests||'[]')}catch(e){}
            const c=colors();
            function safe(id, cfg, fallback){ const canvas=document.getElementById(id); if(!canvas){return;} try{ new Chart(canvas,cfg); }catch(e){ const f=document.getElementById(fallback); if(f) f.classList.remove('d-none'); } }
            safe('adminRoleChart',{type:'bar',data:{labels:['Admins','Managers','Employés'],datasets:[{label:'Actifs',data:[accounts.admin?.active||0,accounts.manager?.active||0,accounts.employee?.active||0],backgroundColor:c.success},{label:'Inactifs',data:[accounts.admin?.inactive||0,accounts.manager?.inactive||0,accounts.employee?.inactive||0],backgroundColor:c.secondary}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{labels:{color:c.text}}},scales:{x:{ticks:{color:c.muted},grid:{color:c.grid}},y:{ticks:{color:c.muted},grid:{color:c.grid},beginAtZero:true,precision:0}}}},'adminRoleChartFallback');
            safe('adminTaskStatusChart',{type:'doughnut',data:{labels:['À faire','En cours','Bloquée','Terminée'],datasets:[{data:[tasks.todo||0,tasks.in_progress||0,tasks.blocked||0,tasks.done||0],backgroundColor:[c.secondary,c.primary,c.danger,c.success],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:c.text}}}}},'adminTaskStatusChartFallback');
            safe('adminCompletionChart',{type:'line',data:{labels:completed.map(d=>d.label),datasets:[{label:'Terminées',data:completed.map(d=>d.total),borderColor:c.success,backgroundColor:c.success,tension:.3}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{labels:{color:c.text}}},scales:{x:{ticks:{color:c.muted},grid:{color:c.grid}},y:{ticks:{color:c.muted},grid:{color:c.grid},beginAtZero:true,precision:0}}}},'adminCompletionChartFallback');
            safe('adminDeptChart',{type:'bar',data:{labels:departments.map(d=>d.name),datasets:[{label:'Employés actifs',data:departments.map(d=>d.employees_count),backgroundColor:c.info,borderRadius:6}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{ticks:{color:c.muted},grid:{color:c.grid}},y:{ticks:{color:c.muted},grid:{color:c.grid},beginAtZero:true,precision:0}}}},'adminDeptChartFallback');
            const reqMap={open:'Ouverte',answered:'Répondue',closed:'Clôturée'};
            safe('adminRequestStatusChart',{type:'bar',data:{labels:requests.map(r=>reqMap[r.status]||r.status),datasets:[{label:'Demandes',data:requests.map(r=>r.total),backgroundColor:[c.warning,c.info,c.success],borderRadius:6}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{ticks:{color:c.muted},grid:{color:c.grid}},y:{ticks:{color:c.muted},grid:{color:c.grid},beginAtZero:true,precision:0}}}},'adminRequestStatusChartFallback');
        });
    </script>
@endpush
