<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Enums\TaskStatus;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskStatusRequest;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskHistory;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskBlocked;
use App\Notifications\TaskUpdated;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TaskController extends Controller
{
    /**
     * Liste des tâches avec filtres.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Task::class);

        $user = auth()->user();

        $query = Task::with(['project', 'assignee', 'creator'])
            ->latest();

        // Le manager voit toutes les tâches.
        // L'employé voit uniquement ses tâches.
        if ($user->isEmployee()) {
            $query->where('assigned_to', $user->id);
        }

        // Filtre par projet.
        if ($request->filled('project_id') && $user->isManager()) {
            $query->where('project_id', $request->project_id);
        }

        // Filtre par employé.
        if ($request->filled('employee_id') && $user->isManager()) {
            $query->where('assigned_to', $request->employee_id);
        }

        // Filtre par statut.
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filtre par priorité.
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        // Filtre des tâches en retard.
        if ($request->filled('overdue') && $request->overdue == '1') {
            $query->whereDate('due_date', '<', now()->toDateString())
                ->where('status', '!=', 'done');
        }

        $tasks = $query->paginate(10)->withQueryString();

        $projects = Project::orderBy('name')->get();

        $employees = User::where('role', 'employee')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('tasks.index', compact(
            'tasks',
            'projects',
            'employees'
        ));
    }

    /**
     * Formulaire de création.
     */
    public function create(): View
    {
        Gate::authorize('create', Task::class);

        $projects = Project::with([
            'users' => function ($query) {
                $query->where('role', 'employee')
                    ->where('is_active', true)
                    ->orderBy('name');
            },
        ])->orderBy('name')->get();

        return view('tasks.create', [
            'projects' => $projects,
            'employeesByProject' => $this->employeesByProject($projects),
            'manageableProjectIds' => $this->manageableProjectIds($projects),
        ]);
    }

    /**
     * Enregistrer une nouvelle tâche.
     */
    public function store(StoreTaskRequest $request): RedirectResponse
    {
        Gate::authorize('create', Task::class);

        $validated = $request->validated();

        $task = Task::create(array_merge($validated, [
            'created_by' => auth()->id(),
            'status' => 'todo',
        ]));

        // Notification envoyée à l'employé assigné.
        if ($task->assigned_to !== null) {
            $assignee = User::find($task->assigned_to);

            if ($assignee) {
                $assignee->notify(new TaskAssigned($task));
            }
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Tâche créée avec succès.');
    }

    /**
     * Consulter une tâche.
     */
    public function show(Task $task): View
    {
        Gate::authorize('view', $task);

        $task->load([
            'project',
            'assignee',
            'creator',
            'histories.user',
            'issues.reporter',
            'issues.resolver',
            'comments.user',
        ]);

        TaskHistory::primeNameMaps($task->histories);

        return view('tasks.show', compact('task'));
    }

    /**
     * Formulaire de modification.
     */
    public function edit(Task $task): View
    {
        Gate::authorize('update', $task);

        $projects = Project::with([
            'users' => function ($query) {
                $query->where('role', 'employee')
                    ->where('is_active', true)
                    ->orderBy('name');
            },
        ])->orderBy('name')->get();

        return view('tasks.edit', [
            'task' => $task,
            'projects' => $projects,
            'employeesByProject' => $this->employeesByProject($projects),
            'manageableProjectIds' => $this->manageableProjectIds($projects),
        ]);
    }

    /**
     * Modifier les informations d'une tâche.
     */
    public function update(StoreTaskRequest $request, Task $task): RedirectResponse
    {
        Gate::authorize('update', $task);

        $validated = $request->validated();

        // Remplir les nouvelles valeurs.
        $task->fill($validated);

        // Vérifier si au moins une valeur a changé.
        $hasChanges = $task->isDirty();

        // Enregistrer les modifications.
        $task->save();

        // Notifier uniquement si une modification existe.
        if ($hasChanges && $task->assigned_to !== null) {
            $assignee = User::find($task->assigned_to);

            if ($assignee) {
                $assignee->notify(new TaskUpdated($task));
            }
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Tâche modifiée avec succès.');
    }

    /**
     * Modifier le statut d'une tâche.
     */
    public function updateStatus(UpdateTaskStatusRequest $request, Task $task): RedirectResponse
    {
        Gate::authorize('updateStatus', $task);

        $validated = $request->validated();
        $status = TaskStatus::from($validated['status']);

        DB::transaction(function () use ($request, $task, $validated, $status): void {
            $task->update([
                'status' => $status->value,
                'blocked_reason' => $status === TaskStatus::BLOCKED
                    ? $validated['blocked_reason']
                    : null,
                'completed_at' => $status === TaskStatus::DONE
                    ? now()
                    : null,
            ]);

            if ($status !== TaskStatus::BLOCKED) {
                return;
            }

            $task->loadMissing('project.manager');

            $hasOpenIssue = $task->issues()
                ->whereIn('status', IssueStatus::openValues())
                ->exists();

            if ($hasOpenIssue) {
                return;
            }

            $issue = Issue::query()->create([
                'task_id' => $task->id,
                'user_id' => $request->user()->id,
                'description' => $validated['blocked_reason'],
                'status' => IssueStatus::OPEN,
            ]);

            $manager = $task->project?->manager;

            if ($manager && $manager->id !== $request->user()->id) {
                $manager->notify(new TaskBlocked($task, $issue, $request->user()));
            }
        });

        return back()->with('success', 'Statut de la tâche mis à jour.');
    }

    /**
     * Suppression logique d'une tâche.
     */
    public function destroy(Task $task): RedirectResponse
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return redirect()
            ->route('tasks.index')
            ->with('success', 'La tâche a été supprimée avec succès.');
    }

    private function employeesByProject(Collection $projects): array
    {
        return $projects->mapWithKeys(function (Project $project): array {
            return [
                $project->id => $project->users->mapWithKeys(fn (User $employee): array => [
                    $employee->id => $employee->name,
                ])->all(),
            ];
        })->all();
    }

    private function manageableProjectIds(Collection $projects): array
    {
        return $projects
            ->filter(fn (Project $project): bool => Gate::allows('manageMembers', $project))
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();
    }
}
