<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        return [
            'admin' => ['admin'],
            'manager' => ['manager'],
            'employee' => ['employee'],
        ];
    }

    #[DataProvider('roles')]
    public function test_profile_page_is_available_to_every_active_role(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee($user->name)
            ->assertSee(strtoupper($role))
            ->assertSee($user->email)
            ->assertSee('Informations personnelles')
            ->assertSee('Sécurité');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'phone' => '+216 12 345 678',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertSame('+216 12 345 678', $user->phone);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->put('/profile/password', [
                'current_password' => 'password',
                'password' => 'NewPassword1!',
                'password_confirmation' => 'NewPassword1!',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('NewPassword1!', $user->fresh()->password));
    }

    public function test_role_and_status_cannot_be_changed_through_profile_update(): void
    {
        $user = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
                'role' => 'admin',
                'is_active' => false,
                'team_id' => null,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('employee', $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_valid_avatar_is_stored_on_public_disk(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/profile');

        $user->refresh();
        $this->assertNotNull($user->profile_photo_path);
        $this->assertSame($user->profile_photo_path, $user->avatar_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);
    }

    public function test_old_avatar_is_deleted_when_replaced(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/old.jpg', 'old-avatar');

        $user = User::factory()->create(['profile_photo_path' => 'avatars/old.jpg', 'avatar_path' => 'avatars/old.jpg']);

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->image('new-avatar.jpg', 200, 200),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        Storage::disk('public')->assertMissing('avatars/old.jpg');
        Storage::disk('public')->assertExists($user->profile_photo_path);
        $this->assertNotSame('avatars/old.jpg', $user->profile_photo_path);
    }

    #[DataProvider('roles')]
    public function test_profile_photo_can_be_deleted_for_each_role_and_user_remains_logged_in(string $role): void
    {
        Storage::fake('public');
        Storage::disk('public')->put("avatars/current-{$role}.jpg", 'current-avatar');

        $user = User::factory()->create([
            'role' => $role,
            'is_active' => true,
            'profile_photo_path' => "avatars/current-{$role}.jpg",
            'avatar_path' => "avatars/current-{$role}.jpg",
        ]);

        $this->actingAs($user)
            ->delete(route('profile.avatar.destroy'))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        Storage::disk('public')->assertMissing("avatars/current-{$role}.jpg");
        $user->refresh();
        $this->assertNull($user->profile_photo_path);
        $this->assertNull($user->avatar_path);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_deleting_photo_does_not_delete_user_projects_or_tasks(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/admin.jpg', 'avatar');

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'profile_photo_path' => 'avatars/admin.jpg',
            'avatar_path' => 'avatars/admin.jpg',
        ]);

        $project = Project::factory()->create(['manager_id' => $admin->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'assigned_to' => $admin->id, 'created_by' => $admin->id]);

        $this->actingAs($admin)
            ->delete(route('profile.avatar.destroy'))
            ->assertRedirect('/profile');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'manager_id' => $admin->id]);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'project_id' => $project->id]);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_photo_deletion_request_cannot_trigger_account_deletion(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/photo.jpg', 'avatar');

        $user = User::factory()->create([
            'role' => 'employee',
            'is_active' => true,
            'profile_photo_path' => 'avatars/photo.jpg',
            'avatar_path' => 'avatars/photo.jpg',
        ]);

        $this->actingAs($user)
            ->delete(route('profile.avatar.destroy'), ['password' => 'password'])
            ->assertRedirect('/profile');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_account_deletion_remains_a_separate_operation(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/photo.jpg', 'avatar');
        $user = User::factory()->create(['role' => 'employee', 'is_active' => true, 'profile_photo_path' => 'avatars/photo.jpg']);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_admin_cannot_delete_own_account_from_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->from('/profile')
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/profile')
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
    }

    public function test_unauthorized_user_cannot_delete_another_users_photo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/victim.jpg', 'avatar');
        $victim = User::factory()->create(['profile_photo_path' => 'avatars/victim.jpg', 'avatar_path' => 'avatars/victim.jpg']);

        $this->delete(route('profile.avatar.destroy'))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('users', ['id' => $victim->id, 'profile_photo_path' => 'avatars/victim.jpg']);
        Storage::disk('public')->assertExists('avatars/victim.jpg');
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create(['role' => 'employee']);

        $response = $this
            ->actingAs($user)
            ->delete('/profile', ['password' => 'password']);

        $response->assertSessionHasNoErrors()->assertRedirect('/');
        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create(['role' => 'employee']);

        $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile', ['password' => 'wrong-password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull($user->fresh());
    }
}
