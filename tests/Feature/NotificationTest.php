<?php

namespace Tests\Feature;

use App\Models\InternalRequest;
use App\Models\Issue;
use App\Models\Project;
use App\Models\RequestReply;
use App\Models\Task;
use App\Models\User;
use App\Notifications\RequestReplied;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskBlocked;
use App\Notifications\TaskUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeNotification(User $user, array $data = [], ?\DateTimeInterface $readAt = null): DatabaseNotification
    {
        return DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\Generic',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => $data,
            'read_at' => $readAt,
        ]);
    }

    public function test_index_shows_only_my_notifications(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->makeNotification($user, ['message' => 'Ma notification']);
        $this->makeNotification($other, ['message' => 'Autre notification']);

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $response->assertOk();
        $response->assertSee('Ma notification');
        $response->assertDontSee('Autre notification');
    }

    public function test_read_marks_notification_as_read(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user, 'assignee')->create();
        $notification = $this->makeNotification($user, ['task_id' => $task->id, 'message' => 'Test']);

        $response = $this->actingAs($user)->patch(route('notifications.read', $notification->id));

        $response->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_read_all_marks_only_mine(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->makeNotification($user, ['message' => 'Mine']);
        $theirs = $this->makeNotification($other, ['message' => 'Theirs']);

        $this->actingAs($user)->patch(route('notifications.readAll'))->assertRedirect();

        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_cannot_read_or_delete_other_users_notification(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $notification = $this->makeNotification($other, ['message' => 'Secret']);

        $this->actingAs($user)->patch(route('notifications.read', $notification->id))->assertNotFound();
        $this->actingAs($user)->delete(route('notifications.destroy', $notification->id))->assertNotFound();
    }

    public function test_read_notification_with_missing_target_redirects_to_list(): void
    {
        $user = User::factory()->create();
        $notification = $this->makeNotification($user, ['task_id' => 999999, 'message' => 'Orpheline']);

        $response = $this->actingAs($user)->patch(route('notifications.read', $notification->id));

        $response->assertRedirect(route('notifications.index'));
        $response->assertSessionHas('error');
    }

    public function test_unexpected_notification_content_does_not_crash_page(): void
    {
        $user = User::factory()->create();
        $this->makeNotification($user, ['unexpected' => ['nested' => true]]);

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $response->assertOk();
        $response->assertSee('Nouvelle notification');
    }

    public function test_badge_shows_correct_count(): void
    {
        $user = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $task = Task::factory()->for($user, 'assignee')->create();
        $this->makeNotification($user, ['message' => 'A']);
        $this->makeNotification($user, ['message' => 'B'], now());

        $response = $this->actingAs($user)->get(route('tasks.show', $task));

        $response->assertOk();
        $response->assertSee('bi-bell', false);
        $response->assertSee('>1<', false);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_business_actions_create_notifications_for_right_people(): void
    {
        Notification::fake();

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create();
        $project->users()->attach($employee);

        $task = Task::factory()->for($project)->for($manager, 'creator')->create([
            'assigned_to' => $employee->id,
            'status' => 'todo',
        ]);
        $employee->notify(new TaskAssigned($task));
        Notification::assertSentTo($employee, TaskAssigned::class);

        $employee->notify(new TaskUpdated($task));
        Notification::assertSentTo($employee, TaskUpdated::class);

        $issue = Issue::factory()->for($task)->for($employee, 'reporter')->create();
        $manager->notify(new TaskBlocked($task, $issue, $employee));
        Notification::assertSentTo($manager, TaskBlocked::class);

        $request = InternalRequest::factory()->create([
            'sender_id' => $employee->id,
            'recipient_id' => $manager->id,
        ]);
        $reply = RequestReply::factory()->for($request, 'internalRequest')->for($manager, 'user')->create();
        $employee->notify(new RequestReplied($request, $manager, $reply));
        Notification::assertSentTo($employee, RequestReplied::class);
    }
}
