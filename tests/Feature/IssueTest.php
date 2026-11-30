<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskBlocked;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class IssueTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocking_task_creates_open_issue(): void
    {
        Notification::fake();

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'in_progress',
        ]);

        $response = $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => 'blocked',
            'blocked_reason' => 'Attente de validation client.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('issues', [
            'task_id' => $task->id,
            'user_id' => $employee->id,
            'description' => 'Attente de validation client.',
            'status' => IssueStatus::OPEN->value,
        ]);
    }

    public function test_second_block_does_not_create_duplicate_open_issue(): void
    {
        Notification::fake();

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'todo',
        ]);

        $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => 'blocked',
            'blocked_reason' => 'Première raison.',
        ]);
        $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => 'blocked',
            'blocked_reason' => 'Deuxième raison.',
        ]);

        $this->assertSame(1, Issue::query()->where('task_id', $task->id)->whereIn('status', IssueStatus::openValues())->count());
    }

    public function test_task_blocked_notification_is_created_for_manager_only(): void
    {
        Notification::fake();

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'todo',
        ]);

        $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => 'blocked',
            'blocked_reason' => 'Blocage technique.',
        ]);

        Notification::assertSentTo($manager, TaskBlocked::class);
        Notification::assertNotSentTo($employee, TaskBlocked::class);
    }

    public function test_project_manager_can_resolve_issue_and_resolved_by_is_set(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->for($employee, 'assignee')->create();
        $issue = Issue::factory()->for($task)->for($employee, 'reporter')->create([
            'status' => IssueStatus::OPEN,
        ]);

        $response = $this->actingAs($manager)->patch(route('issues.resolve', $issue));

        $response->assertRedirect();
        $issue->refresh();
        $this->assertSame(IssueStatus::RESOLVED, $issue->status);
        $this->assertSame($manager->id, $issue->resolved_by);
        $this->assertNotNull($issue->resolved_at);
    }

    public function test_other_manager_cannot_resolve_issue(): void
    {
        $ownerManager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $otherManager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $project = Project::factory()->for($ownerManager, 'manager')->create();
        $task = Task::factory()->for($project)->create();
        $issue = Issue::factory()->for($task)->create(['status' => IssueStatus::OPEN]);

        $response = $this->actingAs($otherManager)->patch(route('issues.resolve', $issue));

        $response->assertForbidden();
    }

    public function test_employee_and_admin_cannot_resolve_issue(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->for($employee, 'assignee')->create();
        $issue = Issue::factory()->for($task)->for($employee, 'reporter')->create(['status' => IssueStatus::OPEN]);

        $this->actingAs($employee)->patch(route('issues.resolve', $issue))->assertForbidden();
        $this->actingAs($admin)->patch(route('issues.resolve', $issue))->assertForbidden();
    }

    public function test_resolving_already_resolved_issue_is_forbidden(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create();
        $issue = Issue::factory()->for($task)->resolved()->create();

        $response = $this->actingAs($manager)->patch(route('issues.resolve', $issue));

        $response->assertForbidden();
    }

    public function test_employee_sees_own_issue_but_not_others(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $otherEmployee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->create();
        $taskA = Task::factory()->for($project)->for($employee, 'assignee')->create();
        $taskB = Task::factory()->for($project)->for($otherEmployee, 'assignee')->create();
        $ownIssue = Issue::factory()->for($taskA)->for($employee, 'reporter')->create(['description' => 'Mon signalement']);
        $otherIssue = Issue::factory()->for($taskB)->for($otherEmployee, 'reporter')->create(['description' => 'Autre signalement']);

        $response = $this->actingAs($employee)->get(route('issues.index'));

        $response->assertOk();
        $response->assertSee('Mon signalement');
        $response->assertDontSee('Autre signalement');
        $this->assertTrue($response->viewData('issues')->contains($ownIssue));
        $this->assertFalse($response->viewData('issues')->contains($otherIssue));
    }

    public function test_manager_dashboard_counts_open_issues_with_same_status_values(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create();

        Issue::factory()->for($task)->create(['status' => 'open']);
        Issue::factory()->for($task)->create(['status' => 'pending']);
        Issue::factory()->for($task)->create(['status' => 'resolved']);

        $response = $this->actingAs($manager)->get(route('manager.dashboard'));

        $response->assertOk();
        $response->assertViewHas('openIssues', 2);
    }
}
