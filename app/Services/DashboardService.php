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

    public function managerDashboard(): array
    {
        return [
            'activeProjects' => Project::count(),

            'overdueTasks' => Task::whereNotNull('due_date')
                ->whereDate('due_date', '<', now()->toDateString())
                ->where('status', '!=', 'done')
                ->count(),

            'openIssues' => Issue::whereIn('status', IssueStatus::openValues())
                ->count(),

            'openRequests' => InternalRequest::where(
                'status',
                RequestStatus::OPEN->value
            )->count(),

            'projectProgress' => Project::withCount([
                'tasks',
                'tasks as completed_tasks_count' => function ($query) {
                    $query->where('status', 'done');
                },
            ])->get(),

            'employeeWorkload' => User::where('role', 'employee')
                ->where('is_active', true)
                ->withCount([
                    'assignedTasks as active_tasks_count' => function ($query) {
                        $query->whereIn('status', [
                            'todo',
                            'in_progress',
                            'blocked',
                        ]);
                    },
                ])
                ->orderByDesc('active_tasks_count')
                ->get(),
        ];
    }

    public function adminDashboard(): array
    {
        return [
            'activeEmployees' => User::where('role', 'employee')
                ->where('is_active', true)
                ->count(),

            'departments' => Department::count(),

            'teams' => Team::count(),

            'openRequests' => InternalRequest::where(
                'status',
                RequestStatus::OPEN->value
            )->count(),

            'employeesByDepartment' => Department::withCount('teams')
                ->with([
                    'teams.users' => function ($query) {
                        $query->where('role', 'employee')
                            ->where('is_active', true);
                    },
                ])
                ->get(),

            'requestsByStatus' => InternalRequest::selectRaw(
                'status, COUNT(*) as total'
            )
                ->groupBy('status')
                ->get(),
        ];
    }
}
