<?php

namespace App\Services;

use App\Enums\IssueStatus;
use App\Enums\RequestStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\InternalRequest;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskHistory;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function employeeDashboard(User $user, int $period = 30): array
    {
        $period = in_array($period, [7, 30, 90], true) ? $period : 30;
        $today = now()->toDateString();
        $periodStart = now()->subDays($period - 1)->startOfDay();
        $periodEnd = now()->endOfDay();

        $baseTaskQuery = Task::query()
            ->where('assigned_to', $user->id)
            ->whereHas('project');

        $todo = (clone $baseTaskQuery)->where('status', TaskStatus::TODO->value)->count();
        $inProgress = (clone $baseTaskQuery)->where('status', TaskStatus::IN_PROGRESS->value)->count();
        $blocked = (clone $baseTaskQuery)->where('status', TaskStatus::BLOCKED->value)->count();
        $done = (clone $baseTaskQuery)->where('status', TaskStatus::DONE->value)->count();
        $overdue = (clone $baseTaskQuery)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->where('status', '!=', TaskStatus::DONE->value)
            ->count();

        $myProjects = $user->projects()->count();
        $sentRequests = InternalRequest::query()->where('sender_id', $user->id)->count();

        $completedInPeriod = (clone $baseTaskQuery)
            ->where('status', TaskStatus::DONE->value)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$periodStart, $periodEnd])
            ->get(['id', 'created_at', 'due_date', 'completed_at']);

        $assignedInPeriod = (clone $baseTaskQuery)
            ->where('created_at', '<=', $periodEnd)
            ->count();

        $completedCount = $completedInPeriod->count();
        $completionRate = $assignedInPeriod > 0 ? round(($completedCount / $assignedInPeriod) * 100, 1) : null;

        $completedWithDueDate = $completedInPeriod->filter(fn (Task $task): bool => $task->due_date !== null);
        $onTimeCount = $completedWithDueDate
            ->filter(fn (Task $task): bool => $task->completed_at?->toDateString() <= $task->due_date?->toDateString())
            ->count();
        $onTimeRate = $completedWithDueDate->count() > 0 ? round(($onTimeCount / $completedWithDueDate->count()) * 100, 1) : null;

        $averageCompletionDays = $completedCount > 0
            ? round($completedInPeriod->avg(fn (Task $task): float => $task->created_at->diffInHours($task->completed_at) / 24), 1)
            : null;

        $statusRaw = (clone $baseTaskQuery)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusDistribution = collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status): array => [
            $status->value => (int) ($statusRaw[$status->value] ?? 0),
        ])->all();

        $priorityRaw = (clone $baseTaskQuery)
            ->where('status', '!=', TaskStatus::DONE->value)
            ->select('priority', DB::raw('COUNT(*) as total'))
            ->groupBy('priority')
            ->pluck('total', 'priority');

        $priorityDistribution = collect(TaskPriority::cases())->mapWithKeys(fn (TaskPriority $priority): array => [
            $priority->value => (int) ($priorityRaw[$priority->value] ?? 0),
        ])->all();

        $completedByDayRaw = (clone $baseTaskQuery)
            ->where('status', TaskStatus::DONE->value)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$periodStart, $periodEnd])
            ->select(DB::raw('DATE(completed_at) as day'), DB::raw('COUNT(*) as total'))
            ->groupBy('day')
            ->pluck('total', 'day');

        $completedByDay = [];
        for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
            $key = $date->toDateString();
            $completedByDay[] = [
                'date' => $key,
                'label' => $date->locale('fr')->isoFormat('DD/MM'),
                'total' => (int) ($completedByDayRaw[$key] ?? 0),
            ];
        }

        $upcomingDeadlines = (clone $baseTaskQuery)
            ->with('project:id,name')
            ->whereNotNull('due_date')
            ->where('status', '!=', TaskStatus::DONE->value)
            ->whereDate('due_date', '>=', $today)
            ->orderBy('due_date')
            ->limit(5)
            ->get(['id', 'title', 'due_date', 'priority', 'status', 'project_id']);

        $projectWorkload = (clone $baseTaskQuery)
            ->where('status', '!=', TaskStatus::DONE->value)
            ->select('project_id', DB::raw('COUNT(*) as total'))
            ->groupBy('project_id')
            ->with('project:id,name')
            ->get()
            ->filter(fn (Task $task): bool => $task->project !== null)
            ->sortByDesc('total')
            ->values()
            ->map(fn (Task $task): array => [
                'project' => $task->project->name,
                'total' => (int) $task->total,
            ])
            ->all();

        $taskIds = Task::query()->where('assigned_to', $user->id)->pluck('id');

        $notificationEvents = $user->notifications()
            ->latest()
            ->limit(8)
            ->get()
            ->map(function ($notification): array {
                $data = is_array($notification->data) ? $notification->data : [];

                return [
                    'date' => $notification->created_at,
                    'label' => $data['message'] ?? $data['title'] ?? 'Nouvelle notification',
                    'url' => route('notifications.read', $notification->id),
                ];
            });

        $historyEvents = TaskHistory::query()
            ->with('task:id,title')
            ->whereIn('task_id', $taskIds)
            ->latest()
            ->limit(8)
            ->get()
            ->map(function (TaskHistory $history): array {
                return [
                    'date' => $history->created_at,
                    'label' => ($history->user?->name ?? 'Système').' '.$history->actionLabel().' sur « '.($history->task?->title ?? 'Tâche supprimée').' »',
                    'url' => $history->task ? route('tasks.show', $history->task) : null,
                ];
            });

        $recentActivity = $notificationEvents
            ->concat($historyEvents)
            ->sortByDesc('date')
            ->take(8)
            ->values()
            ->all();

        return [
            'period' => $period,
            'counts' => [
                'todo' => $todo,
                'in_progress' => $inProgress,
                'blocked' => $blocked,
                'overdue' => $overdue,
                'done' => $done,
                'projects' => $myProjects,
                'sent_requests' => $sentRequests,
            ],
            'productivity' => [
                'completed' => $completedCount,
                'completion_rate' => $completionRate,
                'on_time_rate' => $onTimeRate,
                'average_completion_days' => $averageCompletionDays,
            ],
            'statusDistribution' => $statusDistribution,
            'priorityDistribution' => $priorityDistribution,
            'completedByDay' => $completedByDay,
            'upcomingDeadlines' => $upcomingDeadlines,
            'projectWorkload' => $projectWorkload,
            'recentActivity' => $recentActivity,
        ];
    }

    public function managerDashboard(User $user, int $period = 30): array
    {
        $period = in_array($period, [7, 30, 90], true) ? $period : 30;
        $today = now()->toDateString();
        $periodStart = now()->subDays($period - 1)->startOfDay();
        $periodEnd = now()->endOfDay();

        $managedProjectIds = Project::where('manager_id', $user->id)->pluck('id');
        $taskBase = Task::query()->whereIn('project_id', $managedProjectIds);

        $activeProjects = $managedProjectIds->count();
        $overdueTasks = (clone $taskBase)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->where('status', '!=', TaskStatus::DONE->value)
            ->count();
        $blockedTasks = (clone $taskBase)->where('status', TaskStatus::BLOCKED->value)->count();
        $openIssues = Issue::whereIn('status', IssueStatus::openValues())
            ->whereIn('task_id', (clone $taskBase)->select('id'))
            ->count();
        $openRequests = InternalRequest::where('recipient_id', $user->id)
            ->where('status', RequestStatus::OPEN->value)
            ->count();
        $completedInPeriod = (clone $taskBase)
            ->where('status', TaskStatus::DONE->value)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$periodStart, $periodEnd])
            ->count();

        $totalTasks = (clone $taskBase)->count();
        $doneTasks = (clone $taskBase)->where('status', TaskStatus::DONE->value)->count();
        $completionRate = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100, 1) : null;

        $completedTasks = (clone $taskBase)
            ->where('status', TaskStatus::DONE->value)
            ->whereNotNull('completed_at')
            ->get(['created_at', 'due_date', 'completed_at']);
        $completedWithDueDate = $completedTasks->filter(fn (Task $task): bool => $task->due_date !== null);
        $onTimeCount = $completedWithDueDate
            ->filter(fn (Task $task): bool => $task->completed_at?->toDateString() <= $task->due_date?->toDateString())
            ->count();
        $onTimeRate = $completedWithDueDate->count() > 0 ? round(($onTimeCount / $completedWithDueDate->count()) * 100, 1) : null;
        $averageCompletionDays = $completedTasks->count() > 0
            ? round($completedTasks->avg(fn (Task $task): float => $task->created_at->diffInHours($task->completed_at) / 24), 1)
            : null;

        $projectProgress = Project::where('manager_id', $user->id)
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->where('status', TaskStatus::DONE->value),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (Project $project): array {
                $total = (int) $project->tasks_count;
                $completed = (int) $project->completed_tasks_count;

                return [
                    'name' => $project->name,
                    'total' => $total,
                    'completed' => $completed,
                    'percentage' => $total > 0 ? round(($completed / $total) * 100, 1) : 0.0,
                ];
            })
            ->values()
            ->all();

        $employeeWorkload = User::where('role', 'employee')
            ->where('is_active', true)
            ->whereHas('projects', fn ($query) => $query->where('projects.id', $managedProjectIds->all()))
            ->with(['projects:id'])
            ->get(['id', 'name', 'email'])
            ->map(function (User $employee) use ($managedProjectIds, $today): array {
                $tasks = Task::query()
                    ->whereIn('project_id', $managedProjectIds)
                    ->where('assigned_to', $employee->id)
                    ->where('status', '!=', TaskStatus::DONE->value)
                    ->get(['id', 'status', 'due_date']);

                $overdue = $tasks->filter(fn (Task $task): bool => $task->due_date !== null
                    && $task->due_date->toDateString() < $today
                    && ($task->status instanceof TaskStatus ? $task->status->value : $task->status) !== TaskStatus::DONE->value)->count();
                $blocked = $tasks->filter(fn (Task $task): bool => ($task->status instanceof TaskStatus ? $task->status->value : $task->status) === TaskStatus::BLOCKED->value)->count();
                $active = $tasks->count();

                return [
                    'name' => $employee->name,
                    'email' => $employee->email,
                    'active' => $active,
                    'overdue' => $overdue,
                    'blocked' => $blocked,
                ];
            })
            ->sortByDesc('active')
            ->values()
            ->all();

        $statusRaw = (clone $taskBase)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
        $statusDistribution = collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status): array => [
            $status->value => (int) ($statusRaw[$status->value] ?? 0),
        ])->all();

        $priorityRaw = (clone $taskBase)
            ->where('status', '!=', TaskStatus::DONE->value)
            ->select('priority', DB::raw('COUNT(*) as total'))
            ->groupBy('priority')
            ->pluck('total', 'priority');
        $priorityDistribution = collect(TaskPriority::cases())->mapWithKeys(fn (TaskPriority $priority): array => [
            $priority->value => (int) ($priorityRaw[$priority->value] ?? 0),
        ])->all();

        $completedByDayRaw = (clone $taskBase)
            ->where('status', TaskStatus::DONE->value)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$periodStart, $periodEnd])
            ->select(DB::raw('DATE(completed_at) as day'), DB::raw('COUNT(*) as total'))
            ->groupBy('day')
            ->pluck('total', 'day');
        $completedByDay = [];
        for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
            $key = $date->toDateString();
            $completedByDay[] = [
                'date' => $key,
                'label' => $date->locale('fr')->isoFormat('DD/MM'),
                'total' => (int) ($completedByDayRaw[$key] ?? 0),
            ];
        }

        $openIssuesList = Issue::with(['task:id,title,project_id', 'task.project:id,name', 'user:id,name'])
            ->whereIn('status', IssueStatus::openValues())
            ->whereIn('task_id', (clone $taskBase)->select('id'))
            ->oldest()
            ->limit(5)
            ->get()
            ->map(fn (Issue $issue): array => [
                'task_title' => $issue->task?->title ?? 'Tâche supprimée',
                'task_url' => $issue->task ? route('tasks.show', $issue->task) : null,
                'employee' => $issue->user?->name ?? 'Utilisateur inconnu',
                'age' => $issue->created_at?->locale('fr')->diffForHumans() ?? '—',
            ])
            ->all();

        $pendingRequests = InternalRequest::with('sender:id,name')
            ->where('recipient_id', $user->id)
            ->where('status', RequestStatus::OPEN->value)
            ->oldest()
            ->limit(5)
            ->get()
            ->map(fn (InternalRequest $request): array => [
                'subject' => $request->subject,
                'sender' => $request->sender?->name ?? 'Utilisateur inconnu',
                'age' => $request->created_at?->locale('fr')->diffForHumans() ?? '—',
                'url' => route('requests.show', $request),
            ])
            ->all();

        return [
            'period' => $period,
            'counts' => [
                'activeProjects' => $activeProjects,
                'overdueTasks' => $overdueTasks,
                'blockedTasks' => $blockedTasks,
                'openIssues' => $openIssues,
                'openRequests' => $openRequests,
                'completedInPeriod' => $completedInPeriod,
            ],
            'indicators' => [
                'completion_rate' => $completionRate,
                'on_time_rate' => $onTimeRate,
                'average_completion_days' => $averageCompletionDays,
            ],
            'projectProgress' => $projectProgress,
            'employeeWorkload' => $employeeWorkload,
            'statusDistribution' => $statusDistribution,
            'priorityDistribution' => $priorityDistribution,
            'completedByDay' => $completedByDay,
            'openIssuesList' => $openIssuesList,
            'pendingRequests' => $pendingRequests,
            // Compatibilité avec les tests/vues existants.
            'activeProjects' => $activeProjects,
            'overdueTasks' => $overdueTasks,
            'openIssues' => $openIssues,
            'openRequests' => $openRequests,
        ];
    }

    public function adminDashboard(int $period = 30): array
    {
        $period = in_array($period, [7, 30, 90], true) ? $period : 30;
        $today = now()->toDateString();
        $periodStart = now()->subDays($period - 1)->startOfDay();
        $periodEnd = now()->endOfDay();

        $activeEmployees = User::where('role', 'employee')->where('is_active', true)->count();
        $activeManagers = User::where('role', 'manager')->where('is_active', true)->count();
        $departments = Department::count();
        $teams = Team::count();
        $activeProjects = Project::count();
        $overdueTasks = Task::whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->where('status', '!=', TaskStatus::DONE->value)
            ->count();
        $openRequests = InternalRequest::where('status', RequestStatus::OPEN->value)->count();
        $openIssues = Issue::whereIn('status', IssueStatus::openValues())->count();

        $accountsByRole = collect(['admin', 'manager', 'employee'])->mapWithKeys(function (string $role): array {
            $active = User::where('role', $role)->where('is_active', true)->count();
            $inactive = User::where('role', $role)->where('is_active', false)->count();

            return [$role => ['active' => $active, 'inactive' => $inactive, 'total' => $active + $inactive]];
        })->all();

        $departmentsData = Department::with(['teams.users' => function ($query): void {
            $query->where('role', 'employee')->where('is_active', true);
        }])->get();

        $employeesByDepartment = $departmentsData->map(function (Department $department): array {
            $employeeCount = $department->teams->sum(fn (Team $team): int => $team->users->count());

            return [
                'name' => $department->name,
                'teams_count' => $department->teams->count(),
                'employees_count' => $employeeCount,
            ];
        })->values()->all();

        $unassignedEmployees = User::where('role', 'employee')
            ->where('is_active', true)
            ->whereNull('team_id')
            ->count();
        if ($unassignedEmployees > 0) {
            $employeesByDepartment[] = [
                'name' => 'Non affecté',
                'teams_count' => 0,
                'employees_count' => $unassignedEmployees,
            ];
        }

        $requestsByStatusRaw = InternalRequest::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $requestsByStatus = collect(RequestStatus::cases())->map(function (RequestStatus $status) use ($requestsByStatusRaw): object {
            return (object) [
                'status' => $status->value,
                'total' => (int) ($requestsByStatusRaw[$status->value] ?? 0),
            ];
        });

        $tasksByStatusRaw = Task::select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
        $tasksByStatus = collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status): array => [
            $status->value => (int) ($tasksByStatusRaw[$status->value] ?? 0),
        ])->all();

        $completedByDayRaw = Task::where('status', TaskStatus::DONE->value)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$periodStart, $periodEnd])
            ->select(DB::raw('DATE(completed_at) as day'), DB::raw('COUNT(*) as total'))
            ->groupBy('day')
            ->pluck('total', 'day');
        $completedByDay = [];
        for ($date = $periodStart->copy(); $date->lte($periodEnd); $date->addDay()) {
            $key = $date->toDateString();
            $completedByDay[] = [
                'date' => $key,
                'label' => $date->locale('fr')->isoFormat('DD/MM'),
                'total' => (int) ($completedByDayRaw[$key] ?? 0),
            ];
        }

        $managers = User::where('role', 'manager')
            ->where('is_active', true)
            ->with(['managedProjects:id,manager_id'])
            ->get();

        $managerProjectIds = $managers->flatMap(fn (User $manager) => $manager->managedProjects->pluck('id'))->unique()->values();
        $tasksByProject = Task::whereIn('project_id', $managerProjectIds)
            ->get(['id', 'project_id', 'status', 'due_date'])
            ->groupBy('project_id');
        $openIssuesByTaskId = Issue::whereIn('status', IssueStatus::openValues())
            ->whereIn('task_id', Task::whereIn('project_id', $managerProjectIds)->select('id'))
            ->pluck('task_id')
            ->flip();
        $pendingRequestsByRecipient = InternalRequest::whereIn('recipient_id', $managers->pluck('id'))
            ->where('status', RequestStatus::OPEN->value)
            ->selectRaw('recipient_id, COUNT(*) as total')
            ->groupBy('recipient_id')
            ->pluck('total', 'recipient_id');

        $managerRows = $managers->map(function (User $manager) use ($today, $tasksByProject, $openIssuesByTaskId, $pendingRequestsByRecipient): array {
            $projectIds = $manager->managedProjects->pluck('id');
            $tasks = $projectIds->flatMap(fn ($projectId) => $tasksByProject->get($projectId, collect()));
            $tasksCount = $tasks->count();
            $doneCount = $tasks->where('status', TaskStatus::DONE->value)->count();
            $overdueCount = $tasks->filter(fn (Task $task): bool => $task->due_date !== null
                && $task->due_date->toDateString() < $today
                && ($task->status instanceof TaskStatus ? $task->status->value : $task->status) !== TaskStatus::DONE->value)->count();
            $openIssuesCount = $tasks->filter(fn (Task $task): bool => $openIssuesByTaskId->has($task->id))->count();

            return [
                'name' => $manager->name,
                'projects' => $projectIds->count(),
                'tasks' => $tasksCount,
                'completion_rate' => $tasksCount > 0 ? round(($doneCount / $tasksCount) * 100, 1) : null,
                'overdue' => $overdueCount,
                'open_issues' => $openIssuesCount,
                'pending_requests' => (int) ($pendingRequestsByRecipient[$manager->id] ?? 0),
            ];
        })->sortByDesc('tasks')->values()->all();

        $alerts = [
            'employees_without_team' => User::where('role', 'employee')->where('is_active', true)->whereNull('team_id')->count(),
            'managers_without_project' => User::where('role', 'manager')->where('is_active', true)->doesntHave('managedProjects')->count(),
            'projects_without_member' => Project::doesntHave('users')->count(),
            'tasks_blocked_over_7_days' => Task::where('status', TaskStatus::BLOCKED->value)
                ->where('updated_at', '<=', now()->subDays(7))
                ->count(),
        ];

        $historyEvents = TaskHistory::with(['task:id,title', 'user:id,name'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(function (TaskHistory $history): array {
                return [
                    'date' => $history->created_at,
                    'label' => ($history->user?->name ?? 'Système').' '.$history->actionLabel().' sur « '.($history->task?->title ?? 'Tâche supprimée').' »',
                    'url' => $history->task ? route('tasks.show', $history->task) : null,
                ];
            });

        $requestEvents = InternalRequest::with(['sender:id,name', 'recipient:id,name'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(function (InternalRequest $request): array {
                return [
                    'date' => $request->created_at,
                    'label' => ($request->sender?->name ?? 'Utilisateur').' a envoyé une demande à '.($request->recipient?->name ?? 'destinataire').' : « '.$request->subject.' »',
                    'url' => route('requests.show', $request),
                ];
            });

        $recentActivity = $historyEvents->concat($requestEvents)->sortByDesc('date')->take(8)->values()->all();

        return [
            'period' => $period,
            'counts' => [
                'activeEmployees' => $activeEmployees,
                'activeManagers' => $activeManagers,
                'departments' => $departments,
                'teams' => $teams,
                'activeProjects' => $activeProjects,
                'overdueTasks' => $overdueTasks,
                'openRequests' => $openRequests,
                'openIssues' => $openIssues,
            ],
            'activeEmployees' => $activeEmployees,
            'departments' => $departments,
            'teams' => $teams,
            'openRequests' => $openRequests,
            'accountsByRole' => $accountsByRole,
            'employeesByDepartment' => $employeesByDepartment,
            'requestsByStatus' => $requestsByStatus,
            'tasksByStatus' => $tasksByStatus,
            'completedByDay' => $completedByDay,
            'managerRows' => $managerRows,
            'alerts' => $alerts,
            'recentActivity' => $recentActivity,
        ];
    }
}
