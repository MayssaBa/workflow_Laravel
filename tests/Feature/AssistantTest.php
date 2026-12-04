<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin'],
            'manager' => ['manager'],
            'employee' => ['employee'],
        ];
    }

    public function test_guest_is_redirected_to_login_from_assistant(): void
    {
        $this->get('/assistant')->assertRedirect(route('login'));
    }

    #[DataProvider('roles')]
    public function test_active_user_can_access_assistant(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);

        $this->actingAs($user)->get(route('assistant.index'))
            ->assertOk()
            ->assertViewIs('assistant.index')
            ->assertSee('Assistant IA')
            ->assertSee('data-assistant', false);
    }

    #[DataProvider('roles')]
    public function test_authenticated_layout_exposes_floating_launcher_for_every_role(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);

        $this->actingAs($user)->get(route($role.'.dashboard'))
            ->assertOk()
            ->assertSee('teamo-ai-launcher', false)
            ->assertSee('href="'.route('assistant.index').'"', false);
    }

    public function test_floating_launcher_is_not_rendered_on_assistant_page(): void
    {
        $user = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)->get(route('assistant.index'))
            ->assertOk()
            ->assertDontSee('teamo-ai-launcher', false);
    }

    public function test_inactive_user_cannot_access_assistant(): void
    {
        $user = User::factory()->create(['role' => 'employee', 'is_active' => false]);

        $this->actingAs($user)->get(route('assistant.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
