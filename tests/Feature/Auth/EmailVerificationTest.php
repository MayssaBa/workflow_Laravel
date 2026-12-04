<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_user_can_access_dashboard(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)->followingRedirects()->get('/dashboard')
            ->assertOk();
    }
}
