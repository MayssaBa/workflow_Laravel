<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskHistory;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskBlocked;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_workflow_from_project_creation_to_completed_task_and_dashboards(): void
    {
        Notification::fake();

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($manager)->post(route('projects.store'), [
            'name' => 'Refonte du portail',
            'description' => 'Migration du portail interne.',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
        ])->assertRedirect();

        $project = Project::query()->firstOrFail();
        $this->assertSame($manager->id, $project->manager_id);

        $this->actingAs($manager)->post(route('projects.members.store', $project), [
            'user_id' => $employee->id,
        ])->assertRedirect(route('projects.show', $project));

        $this->assertTrue($project->users()->whereKey($employee->id)->exists());

        $this->actingAs($manager)->post(route('tasks.store'), [
            'title' => 'Migrer la page d\'accueil',
            'description' => 'Déplacer le contenu historique.',
            'priority' => 'high',
            'due_date' => now()->addDays(5)->toDateString(),
            'project_id' => $project->id,
            'assigned_to' => $employee->id,
        ])->assertRedirect();

        $task = Task::query()->firstOrFail();
        $this->assertSame($employee->id, $task->assigned_to);
        $this->assertSame('todo', $task->status);
        Notification::assertSentTo($employee, TaskAssigned::class);

        $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => 'blocked',
            'blocked_reason' => 'Accès aux identifiants manquant.',
        ])->assertRedirect();

        $task->refresh();
        $this->assertSame('blocked', $task->status);
        $this->assertSame('Accès aux identifiants manquant.', $task->blocked_reason);

        $issue = Issue::query()->where('task_id', $task->id)->firstOrFail();
        $this->assertSame($employee->id, $issue->user_id);
        $this->assertSame(IssueStatus::OPEN, $issue->status);
        Notification::assertSentTo($manager, TaskBlocked::class);

        $this->actingAs($manager)->get(route('manager.dashboard'))
            ->assertOk()
            ->assertViewHas('counts', fn ($counts) => $counts['blockedTasks'] === 1 && $counts['openIssues'] === 1);

        $this->actingAs($manager)->patch(route('issues.resolve', $issue))->assertRedirect();

        $issue->refresh();
        $this->assertSame(IssueStatus::RESOLVED, $issue->status);
        $this->assertSame($manager->id, $issue->resolved_by);
        $this->assertNotNull($issue->resolved_at);

        $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => 'done',
        ])->assertRedirect();

        $task->refresh();
        $this->assertSame('done', $task->status);
        $this->assertNotNull($task->completed_at);
        $this->assertNull($task->blocked_reason);

        $histories = TaskHistory::query()
            ->where('task_id', $task->id)
            ->orderBy('id')
            ->get();

        $this->assertTrue($histories->contains('action', 'created'));
        $this->assertTrue($histories->contains('action', 'status_changed'));
        $this->assertTrue($histories->contains('action', 'closed'));

        $created = $histories->firstWhere('action', 'created');
        $blocked = $histories->firstWhere('action', 'status_changed');
        $closed = $histories->firstWhere('action', 'closed');

        $this->assertSame($manager->id, $created->user_id);
        $this->assertSame($employee->id, $blocked->user_id);
        $this->assertSame($employee->id, $closed->user_id);

        $this->actingAs($manager)->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('Historique de la tâche')
            ->assertSee('a clôturé la tâche');

        $this->actingAs($manager)->get(route('manager.dashboard'))
            ->assertOk()
            ->assertViewHas('counts', fn ($counts) => $counts['activeProjects'] === 1
                && $counts['blockedTasks'] === 0
                && $counts['openIssues'] === 0
                && $counts['overdueTasks'] === 0
                && $counts['completedInPeriod'] === 1);

        $this->actingAs($employee)->get(route('employee.dashboard'))
            ->assertOk()
            ->assertViewHas('counts', fn ($counts) => $counts['done'] === 1
                && $counts['blocked'] === 0
                && $counts['overdue'] === 0);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('counts', fn ($counts) => $counts['activeProjects'] === 1
                && $counts['openIssues'] === 0
                && $counts['overdueTasks'] === 0);
    }
}
