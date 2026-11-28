<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskStatusUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_update_status_of_own_task(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $project->users()->attach($employee);
        $task = Task::factory()->for($project)->create([
            'assigned_to' => $employee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $response = $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertSame(TaskStatus::IN_PROGRESS->value, $task->fresh()->status);
    }

    public function test_employee_cannot_update_status_of_another_users_task(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $otherEmployee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create([
            'assigned_to' => $otherEmployee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $response = $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);

        $response->assertForbidden();
        $this->assertSame(TaskStatus::TODO->value, $task->fresh()->status);
    }

    public function test_manager_can_update_status_of_task_in_own_project(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $project->users()->attach($employee);
        $task = Task::factory()->for($project)->create([
            'assigned_to' => $employee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $response = $this->actingAs($manager)->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertSame(TaskStatus::IN_PROGRESS->value, $task->fresh()->status);
    }

    public function test_admin_cannot_update_task_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create([
            'assigned_to' => $employee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $response = $this->actingAs($admin)->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);

        $response->assertForbidden();
        $this->assertSame(TaskStatus::TODO->value, $task->fresh()->status);
    }

    public function test_blocked_status_requires_description(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create([
            'assigned_to' => $employee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $response = $this->actingAs($employee)->from(route('tasks.show', $task))->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::BLOCKED->value,
            'blocked_reason' => '',
        ]);

        $response->assertRedirect(route('tasks.show', $task));
        $response->assertSessionHasErrors([
            'blocked_reason' => 'Veuillez indiquer la raison du blocage lorsque la tâche est bloquée.',
        ]);
        $this->assertSame(TaskStatus::TODO->value, $task->fresh()->status);
    }

    public function test_completed_at_is_set_when_done_and_cleared_when_leaving_done(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create([
            'assigned_to' => $employee->id,
            'status' => TaskStatus::IN_PROGRESS->value,
            'completed_at' => null,
        ]);

        $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::DONE->value,
        ])->assertRedirect();

        $task->refresh();
        $this->assertSame(TaskStatus::DONE->value, $task->status instanceof \BackedEnum ? $task->status->value : $task->status);
        $this->assertNotNull($task->completed_at);

        $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::IN_PROGRESS->value,
        ])->assertRedirect();

        $task->refresh();
        $this->assertSame(TaskStatus::IN_PROGRESS->value, $task->status instanceof \BackedEnum ? $task->status->value : $task->status);
        $this->assertNull($task->completed_at);
    }

    public function test_guest_is_redirected_to_login_when_updating_task_status(): void
    {
        $task = Task::factory()->create();

        $response = $this->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::DONE->value,
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_inactive_user_cannot_update_task_status(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => false]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create([
            'assigned_to' => $employee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $response = $this->actingAs($employee)->patch(route('tasks.status.update', $task), [
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(TaskStatus::TODO->value, $task->fresh()->status);
    }
}
