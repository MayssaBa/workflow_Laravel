<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_comment_on_own_task(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $task = Task::factory()->for($employee, 'assignee')->create();

        $response = $this->actingAs($employee)->post(route('comments.store', $task), [
            'body' => 'Mon commentaire',
        ]);

        $response->assertRedirect(route('tasks.show', $task));
        $this->assertDatabaseHas('comments', [
            'task_id' => $task->id,
            'user_id' => $employee->id,
            'body' => 'Mon commentaire',
        ]);
    }

    public function test_employee_cannot_comment_on_another_users_task(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $task = Task::factory()->for($other, 'assignee')->create();

        $response = $this->actingAs($employee)->post(route('comments.store', $task), [
            'body' => 'Tentative',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('comments', 0);
    }

    public function test_manager_can_comment_on_task_in_owned_project(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create();

        $response = $this->actingAs($manager)->post(route('comments.store', $task), [
            'body' => 'Commentaire manager',
        ]);

        $response->assertRedirect(route('tasks.show', $task));
        $this->assertDatabaseHas('comments', ['task_id' => $task->id, 'user_id' => $manager->id]);
    }

    public function test_manager_cannot_comment_on_task_in_other_project(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $otherManager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $project = Project::factory()->for($otherManager, 'manager')->create();
        $task = Task::factory()->for($project)->create();

        $response = $this->actingAs($manager)->post(route('comments.store', $task), [
            'body' => 'Interdit',
        ]);

        $response->assertForbidden();
    }

    public function test_admin_cannot_comment_but_can_see_comments_if_he_can_view_task(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $task = Task::factory()->for($project)->create();
        Comment::factory()->for($task)->for($manager, 'user')->create(['body' => 'Commentaire visible']);

        $this->actingAs($admin)->post(route('comments.store', $task), ['body' => 'Admin'])
            ->assertForbidden();

        $this->actingAs($manager)->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('Commentaire visible');
    }

    public function test_empty_or_too_long_comment_is_rejected(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $task = Task::factory()->for($employee, 'assignee')->create();

        $this->actingAs($employee)
            ->from(route('tasks.show', $task))
            ->post(route('comments.store', $task), ['body' => ''])
            ->assertRedirect(route('tasks.show', $task))
            ->assertSessionHasErrors(['body']);

        $this->actingAs($employee)
            ->from(route('tasks.show', $task))
            ->post(route('comments.store', $task), ['body' => str_repeat('a', 1001)])
            ->assertRedirect(route('tasks.show', $task))
            ->assertSessionHasErrors(['body']);
    }

    public function test_user_id_is_forced_to_authenticated_user(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $task = Task::factory()->for($employee, 'assignee')->create();

        $this->actingAs($employee)->post(route('comments.store', $task), [
            'body' => 'Test',
            'user_id' => $other->id,
            'task_id' => 999,
        ]);

        $this->assertDatabaseHas('comments', [
            'task_id' => $task->id,
            'user_id' => $employee->id,
            'body' => 'Test',
        ]);
    }

    public function test_author_can_delete_comment_and_third_party_cannot(): void
    {
        $author = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $task = Task::factory()->for($author, 'assignee')->create();
        $comment = Comment::factory()->for($task)->for($author, 'user')->create();
        $otherTask = Task::factory()->for($other, 'assignee')->create();
        $commentOnOtherTask = Comment::factory()->for($otherTask)->for($author, 'user')->create();

        $this->actingAs($other)->delete(route('comments.destroy', $comment))->assertForbidden();

        $this->actingAs($author)->delete(route('comments.destroy', $comment))
            ->assertRedirect(route('tasks.show', $task));
        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('comments', ['id' => $commentOnOtherTask->id]);
    }

    public function test_comment_body_is_escaped(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $task = Task::factory()->for($employee, 'assignee')->create();
        Comment::factory()->for($task)->for($employee, 'user')->create([
            'body' => '<script>alert("xss")</script>',
        ]);

        $response = $this->actingAs($employee)->get(route('tasks.show', $task));

        $response->assertOk();
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }

    public function test_guest_is_redirected_and_inactive_user_is_rejected(): void
    {
        $task = Task::factory()->create();

        $this->post(route('comments.store', $task), ['body' => 'Hello'])
            ->assertRedirect(route('login'));

        $inactive = User::factory()->create(['role' => 'employee', 'is_active' => false]);
        $ownTask = Task::factory()->for($inactive, 'assignee')->create();

        $this->actingAs($inactive)
            ->post(route('comments.store', $ownTask), ['body' => 'Hello'])
            ->assertRedirect(route('login'));
    }
}
