<?php

namespace App\Services\Assistant\Tools;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\User;

class GetProjectSummaryTool implements AssistantTool
{
    public function name(): string
    {
        return 'get_project_summary';
    }

    public function description(): string
    {
        return 'Résume les projets visibles: admin tous les projets, manager ses projets gérés, employé projets dont il est membre. Inclut avancement des tâches.';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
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

        $query = Project::query()
            ->with(['manager:id,name'])
            ->withCount([
                'tasks as tasks_total',
                'tasks as tasks_done' => fn ($q) => $q->where('status', TaskStatus::DONE->value),
                'tasks as tasks_in_progress' => fn ($q) => $q->where('status', TaskStatus::IN_PROGRESS->value),
                'tasks as tasks_blocked' => fn ($q) => $q->where('status', TaskStatus::BLOCKED->value),
                'users as members_count',
            ])
            ->select(['id', 'name', 'manager_id', 'end_date']);

        if ($user->isAdmin()) {
            // Global access.
        } elseif ($user->isManager()) {
            $query->where('manager_id', $user->id);
        } else {
            $query->whereHas('users', fn ($q) => $q->whereKey($user->id));
        }

        $projectName = $arguments['project_name'] ?? null;
        if (is_string($projectName) && trim($projectName) !== '') {
            $query->where('name', 'like', '%'.trim($projectName).'%');
        }

        $projects = $query->orderBy('name')->limit($limit + 1)->get();
        $truncated = $projects->count() > $limit;

        $rows = $projects->take($limit)->map(function (Project $project) use ($user): array {
            $total = (int) $project->tasks_total;
            $done = (int) $project->tasks_done;
            $progress = $total > 0 ? (int) round(($done / $total) * 100) : 0;

            $row = [
                'name' => $project->name,
                'manager' => $project->manager?->name,
                'tasks_total' => $total,
                'tasks_done' => $done,
                'tasks_in_progress' => (int) $project->tasks_in_progress,
                'tasks_blocked' => (int) $project->tasks_blocked,
                'progress_percent' => $progress,
            ];

            if ($user->isAdmin() || $user->isManager()) {
                $row['members_count'] = (int) $project->members_count;
                $row['end_date'] = $project->end_date?->format('d/m/Y');
            }

            return $row;
        })->values()->all();

        return [
            'projects' => $rows,
            'count' => count($rows),
            'truncated' => $truncated,
        ];
    }
}
