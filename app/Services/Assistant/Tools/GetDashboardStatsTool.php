<?php

namespace App\Services\Assistant\Tools;

use App\Enums\IssueStatus;
use App\Enums\RequestStatus;
use App\Enums\TaskStatus;
use App\Models\InternalRequest;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class GetDashboardStatsTool implements AssistantTool
{
    public function name(): string
    {
        return 'get_dashboard_stats';
    }

    public function description(): string
    {
        return 'Donne des statistiques: admin globales (toute l\'application), manager limitées à ses projets gérés.';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) [],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function allowedRoles(): array
    {
        return ['admin', 'manager'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(User $user, array $arguments): array
    {
        if ($user->isAdmin()) {
            return [
                'scope' => 'global',
                'projects_total' => Project::count(),
                'tasks_total' => Task::count(),
                'tasks_todo' => Task::where('status', TaskStatus::TODO->value)->count(),
                'tasks_in_progress' => Task::where('status', TaskStatus::IN_PROGRESS->value)->count(),
                'tasks_blocked' => Task::where('status', TaskStatus::BLOCKED->value)->count(),
                'tasks_done' => Task::where('status', TaskStatus::DONE->value)->count(),
                'tasks_overdue' => Task::whereNotNull('due_date')->whereDate('due_date', '<', today())->where('status', '!=', TaskStatus::DONE->value)->count(),
                'employees_active' => User::where('role', 'employee')->where('is_active', true)->count(),
                'managers_active' => User::where('role', 'manager')->where('is_active', true)->count(),
                'open_requests' => InternalRequest::where('status', RequestStatus::OPEN->value)->count(),
                'open_issues' => Issue::whereIn('status', IssueStatus::openValues())->count(),
            ];
        }

        $projectIds = $user->managedProjects()->pluck('id');
        $taskQuery = Task::query()->whereIn('project_id', $projectIds);

        return [
            'scope' => 'mes_projets_geres',
            'projects_total' => $projectIds->count(),
            'tasks_total' => (clone $taskQuery)->count(),
            'tasks_todo' => (clone $taskQuery)->where('status', TaskStatus::TODO->value)->count(),
            'tasks_in_progress' => (clone $taskQuery)->where('status', TaskStatus::IN_PROGRESS->value)->count(),
            'tasks_blocked' => (clone $taskQuery)->where('status', TaskStatus::BLOCKED->value)->count(),
            'tasks_done' => (clone $taskQuery)->where('status', TaskStatus::DONE->value)->count(),
            'tasks_overdue' => (clone $taskQuery)->whereNotNull('due_date')->whereDate('due_date', '<', today())->where('status', '!=', TaskStatus::DONE->value)->count(),
            'open_requests' => InternalRequest::where('recipient_id', $user->id)->where('status', RequestStatus::OPEN->value)->count(),
            'open_issues' => Issue::whereIn('status', IssueStatus::openValues())->whereIn('task_id', (clone $taskQuery)->select('id'))->count(),
        ];
    }
}
