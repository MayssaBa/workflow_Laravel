<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function show(Request $request, DashboardService $dashboardService): View
    {
        $user = Auth::user();

        $period = (int) $request->query('period', 30);
        if (! in_array($period, [7, 30, 90], true)) {
            $period = 30;
        }

        if ($user->isAdmin()) {
            return view(
                'dashboard.admin',
                $dashboardService->adminDashboard($period)
            );
        }

        if ($user->isManager()) {
            return view(
                'dashboard.manager',
                $dashboardService->managerDashboard($user, $period)
            );
        }

        return view(
            'dashboard.employee',
            $dashboardService->employeeDashboard($user, $period)
        );
    }

    public function employeeCalendar(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isEmployee(), 403);

        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
        ]);

        $start = Carbon::parse($validated['start'])->startOfDay();
        $end = Carbon::parse($validated['end'])->endOfDay();
        if ($start->diffInDays($end) > 120) {
            $end = $start->copy()->addDays(120)->endOfDay();
        }

        $today = now()->toDateString();

        $tasks = Task::query()
            ->where('assigned_to', $user->id)
            ->whereHas('project')
            ->whereNotNull('due_date')
            ->where('status', '!=', TaskStatus::DONE->value)
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'title', 'due_date', 'priority', 'status']);

        $events = $tasks->map(function (Task $task) use ($today): array {
            $priority = $task->priority instanceof \BackedEnum ? $task->priority->value : (string) $task->priority;
            $isOverdue = $task->due_date?->toDateString() < $today;

            $color = match (true) {
                $isOverdue => '#dc3545',
                $priority === 'urgent' => '#b02a37',
                $priority === 'high' => '#fd7e14',
                $priority === 'medium' => '#0d6efd',
                default => '#6c757d',
            };

            return [
                'id' => $task->id,
                'title' => $task->title,
                'start' => $task->due_date?->toDateString(),
                'allDay' => true,
                'url' => route('tasks.show', $task),
                'backgroundColor' => $color,
                'borderColor' => $color,
            ];
        })->values();

        return response()->json($events);
    }

    public function managerCalendar(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isManager(), 403);

        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
        ]);

        $start = Carbon::parse($validated['start'])->startOfDay();
        $end = Carbon::parse($validated['end'])->endOfDay();
        if ($start->diffInDays($end) > 120) {
            $end = $start->copy()->addDays(120)->endOfDay();
        }

        $today = now()->toDateString();
        $managedProjectIds = Project::where('manager_id', $user->id)->pluck('id');

        $tasks = Task::query()
            ->whereIn('project_id', $managedProjectIds)
            ->whereNotNull('due_date')
            ->where('status', '!=', TaskStatus::DONE->value)
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'title', 'due_date', 'priority', 'status']);

        $events = $tasks->map(function (Task $task) use ($today): array {
            $priority = $task->priority instanceof \BackedEnum ? $task->priority->value : (string) $task->priority;
            $isOverdue = $task->due_date?->toDateString() < $today;
            $color = match (true) {
                $isOverdue => '#dc3545',
                $priority === 'urgent' => '#b02a37',
                $priority === 'high' => '#fd7e14',
                $priority === 'medium' => '#0d6efd',
                default => '#6c757d',
            };

            return [
                'id' => $task->id,
                'title' => $task->title,
                'start' => $task->due_date?->toDateString(),
                'allDay' => true,
                'url' => route('tasks.show', $task),
                'backgroundColor' => $color,
                'borderColor' => $color,
            ];
        })->values();

        return response()->json($events);
    }
}
