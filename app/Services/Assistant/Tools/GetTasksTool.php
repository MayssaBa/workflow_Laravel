<?php

namespace App\Services\Assistant\Tools;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\Rule;

class GetTasksTool implements AssistantTool
{
    public function name(): string
    {
        return 'get_tasks';
    }

    public function description(): string
    {
        return 'Liste les tâches visibles selon le rôle: admin toutes les tâches, manager tâches des projets qu\'il gère, employé ses tâches. Utile pour "toutes les tâches", "tâches du projet", "tâches assignées à...".';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'status' => [
                    'type' => 'string',
                    'description' => 'Filtre statut: todo, in_progress, blocked, done.',
                    'enum' => array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::cases()),
                ],
                'overdue_only' => [
                    'type' => 'boolean',
                    'description' => 'Uniquement les tâches en retard.',
                ],
                'project_name' => [
                    'type' => 'string',
                    'description' => 'Filtre optionnel sur le nom du projet (contient).',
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
            'status' => ['nullable', Rule::in(array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::cases()))],
            'overdue_only' => ['nullable', 'boolean'],
            'project_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function allowedRoles(): array
    {
        return ['admin', 'manager', 'employee'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(User $user, array $arguments): array
    {
        $limit = (int) config('assistant.max_results', 10);

        $query = Task::query()
            ->with(['project:id,name,manager_id', 'project.manager:id,name', 'assignee:id,name'])
            ->select(['id', 'title', 'project_id', 'assigned_to', 'status', 'priority', 'due_date']);

        if ($user->isAdmin()) {
            // Global access.
        } elseif ($user->isManager()) {
            $query->whereHas('project', fn ($q) => $q->where('manager_id', $user->id));
        } else {
            $query->where('assigned_to', $user->id);
        }

        $status = $arguments['status'] ?? null;
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        if (($arguments['overdue_only'] ?? false) === true) {
            $query->whereNotNull('due_date')
                ->whereDate('due_date', '<', today())
                ->where('status', '!=', TaskStatus::DONE->value);
        }

        $projectName = $arguments['project_name'] ?? null;
        if (is_string($projectName) && trim($projectName) !== '') {
            $query->whereHas('project', fn ($q) => $q->where('name', 'like', '%'.trim($projectName).'%'));
        }

        $totalCount = (clone $query)->count();

        $tasks = $query
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $truncated = $tasks->count() > $limit;

        $rows = $tasks->take($limit)->map(function (Task $task) use ($user): array {
            $status = TaskStatus::tryFrom((string) $task->status);
            $priority = TaskPriority::tryFrom((string) $task->priority);

            $row = [
                'title' => $task->title,
                'project' => $task->project?->name,
                'status' => $status?->label() ?? (string) $task->status,
                'priority' => $priority?->label() ?? (string) $task->priority,
                'due_date' => $task->due_date?->format('d/m/Y'),
                'overdue' => $task->due_date !== null
                    && $task->due_date->isBefore(today())
                    && $task->status !== TaskStatus::DONE->value,
            ];

            if ($user->isAdmin() || $user->isManager()) {
                $row['assigned_to'] = $task->assignee?->name;
                $row['project_manager'] = $task->project?->manager?->name;
            }

            return $row;
        })->values()->all();

        return [
            'tasks' => $rows,
            'count' => count($rows),
            'total_count' => $totalCount,
            'truncated' => $truncated,
        ];
    }
}
