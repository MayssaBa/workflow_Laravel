<?php

namespace App\Services\Assistant\Tools;

use App\Enums\TaskStatus;
use App\Models\User;

class GetTeamWorkloadTool implements AssistantTool
{
    public function name(): string
    {
        return 'get_team_workload';
    }

    public function description(): string
    {
        return 'Donne la charge de travail des employés: admin tous les employés actifs, manager employés membres de ses projets gérés.';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'employee_name' => [
                    'type' => 'string',
                    'description' => 'Filtre optionnel sur le nom employé (contient).',
                ],
                'roles' => [
                    'type' => 'array',
                    'description' => 'Roles to include. Use both employee and manager for a global workload request.',
                    'items' => [
                        'type' => 'string',
                        'enum' => ['employee', 'manager'],
                    ],
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'employee_name' => ['nullable', 'string', 'max:150'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'in:employee,manager'],
        ];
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
        if (! $user->isAdmin() && ! $user->isManager()) {
            return ['employees' => [], 'count' => 0, 'truncated' => false];
        }

        $limit = (int) config('assistant.max_results', 10);
        $roles = $arguments['roles'] ?? ['employee'];
        $roles = is_array($roles) && $roles !== [] ? $roles : ['employee'];

        $query = User::query()
            ->whereIn('role', $roles)
            ->where('is_active', true)
            ->select(['id', 'name', 'role']);

        if ($user->isManager()) {
            $projectIds = $user->managedProjects()->pluck('id');
            $query->where('role', 'employee')
                ->whereHas('projects', fn ($projectQuery) => $projectQuery->whereIn('projects.id', $projectIds))
                ->with([
                    'projects' => fn ($projectQuery) => $projectQuery
                        ->whereIn('projects.id', $projectIds)
                        ->select(['projects.id', 'projects.name']),
                ])
                ->withCount($this->taskCountsForProjects($projectIds->all()));
        } else {
            $query->withCount($this->taskCounts());
        }

        $name = $arguments['employee_name'] ?? null;
        if (is_string($name) && trim($name) !== '') {
            $query->where('name', 'like', '%'.trim($name).'%');
        }

        $users = $query->orderBy('name')->limit($limit + 1)->get();
        $truncated = $users->count() > $limit;

        $rows = $users->take($limit)->map(function (User $listedUser) use ($user): array {
            $row = [
                'name' => $listedUser->name,
                'role' => $listedUser->role,
                'tasks_total' => (int) $listedUser->tasks_total,
                'tasks_done' => (int) $listedUser->tasks_done,
                'tasks_in_progress' => (int) $listedUser->tasks_in_progress,
                'tasks_blocked' => (int) $listedUser->tasks_blocked,
                'tasks_overdue' => (int) $listedUser->tasks_overdue,
            ];

            if ($user->isManager()) {
                $row['projects'] = $listedUser->projects
                    ->pluck('name')
                    ->values()
                    ->all();
            }

            return $row;
        })->values()->all();

        return [
            'employees' => $rows,
            'count' => count($rows),
            'truncated' => $truncated,
        ];
    }

    /**
     * @return array<string, \Closure>
     */
    private function taskCounts(): array
    {
        return [
            'assignedTasks as tasks_total' => fn ($query) => $query,
            'assignedTasks as tasks_done' => fn ($query) => $query->where('status', TaskStatus::DONE->value),
            'assignedTasks as tasks_in_progress' => fn ($query) => $query->where('status', TaskStatus::IN_PROGRESS->value),
            'assignedTasks as tasks_blocked' => fn ($query) => $query->where('status', TaskStatus::BLOCKED->value),
            'assignedTasks as tasks_overdue' => fn ($query) => $query
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', today())
                ->where('status', '!=', TaskStatus::DONE->value),
        ];
    }

    /**
     * @param  array<int, int>  $projectIds
     * @return array<string, \Closure>
     */
    private function taskCountsForProjects(array $projectIds): array
    {
        return [
            'assignedTasks as tasks_total' => fn ($query) => $query->whereIn('project_id', $projectIds),
            'assignedTasks as tasks_done' => fn ($query) => $query
                ->whereIn('project_id', $projectIds)
                ->where('status', TaskStatus::DONE->value),
            'assignedTasks as tasks_in_progress' => fn ($query) => $query
                ->whereIn('project_id', $projectIds)
                ->where('status', TaskStatus::IN_PROGRESS->value),
            'assignedTasks as tasks_blocked' => fn ($query) => $query
                ->whereIn('project_id', $projectIds)
                ->where('status', TaskStatus::BLOCKED->value),
            'assignedTasks as tasks_overdue' => fn ($query) => $query
                ->whereIn('project_id', $projectIds)
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', today())
                ->where('status', '!=', TaskStatus::DONE->value),
        ];
    }
}
