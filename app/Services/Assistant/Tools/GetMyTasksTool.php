<?php

namespace App\Services\Assistant\Tools;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\Rule;

class GetMyTasksTool implements AssistantTool
{
    public function name(): string
    {
        return 'get_my_tasks';
    }

    public function description(): string
    {
        return "Liste les tâches assignées à l'utilisateur connecté, avec leur projet, statut, priorité et échéance.";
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
                    'description' => 'Statut de la tâche. Valeurs possibles : todo (À faire), in_progress (En cours), blocked (Bloquée), done (Terminée).',
                    'enum' => array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::cases()),
                ],
                'overdue_only' => [
                    'type' => 'boolean',
                    'description' => 'Ne renvoyer que les tâches en retard (échéance dépassée et non terminées).',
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
            'status' => [
                'nullable',
                Rule::in(array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::cases())),
            ],
            'overdue_only' => ['nullable', 'boolean'],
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
            ->where('assigned_to', $user->id)
            ->with(['project:id,name'])
            ->select(['id', 'title', 'project_id', 'status', 'priority', 'due_date', 'completed_at']);

        $status = $arguments['status'] ?? null;

        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        if (($arguments['overdue_only'] ?? false) === true) {
            $query->whereNotNull('due_date')
                ->whereDate('due_date', '<', today())
                ->where('status', '!=', TaskStatus::DONE->value);
        }

        $tasks = $query
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $truncated = $tasks->count() > $limit;

        $rows = $tasks->take($limit)->map(function (Task $task): array {
            $status = TaskStatus::tryFrom((string) $task->status);
            $priority = TaskPriority::tryFrom((string) $task->priority);

            return [
                'title' => $task->title,
                'project' => $task->project?->name,
                'status' => $status?->label() ?? (string) $task->status,
                'priority' => $priority?->label() ?? (string) $task->priority,
                'due_date' => $task->due_date?->format('d/m/Y'),
                'overdue' => $task->due_date !== null
                    && $task->due_date->isBefore(today())
                    && $task->status !== TaskStatus::DONE->value,
            ];
        })->values()->all();

        return [
            'tasks' => $rows,
            'count' => count($rows),
            'truncated' => $truncated,
        ];
    }
}
