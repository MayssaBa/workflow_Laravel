<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EmployeeAccountCreatedNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class EmployeeAccountEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creation_marks_account_verified_and_sends_set_password_email(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->post(route('admin.employees.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.employees.index'));

        $employee = User::where('email', 'nouvel.employe@example.com')->firstOrFail();

        $this->assertNotNull($employee->email_verified_at);

        Notification::assertSentTo(
            $employee,
            EmployeeAccountCreatedNotification::class,
            function (EmployeeAccountCreatedNotification $notification) use ($employee): bool {
                $this->assertNotEmpty($notification->token);
                $this->assertDatabaseHas('password_reset_tokens', ['email' => $employee->email]);

                return true;
            }
        );
    }

    public function test_account_is_kept_when_welcome_email_fails(): void
    {
        $this->mock(Dispatcher::class, function (MockInterface $mock): void {
            $mock->shouldReceive('send')->andThrow(new RuntimeException('Service e-mail indisponible.'));
        });

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->post(route('admin.employees.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.employees.index'))
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('users', ['email' => 'nouvel.employe@example.com']);
    }

    public function test_only_admin_can_create_employee_accounts(): void
    {
        foreach (['manager', 'employee'] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);

            $this->actingAs($user)
                ->post(route('admin.employees.store'), $this->payload())
                ->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'nouvel.employe@example.com']);
    }

    public function test_branded_mail_views_render_in_french(): void
    {
        $user = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $verification = view('emails.verify-email', [
            'user' => $user,
            'verificationUrl' => 'https://teamo.test/verify-email',
        ])->render();

        $welcome = view('emails.employee-account-created', [
            'user' => $user,
            'setPasswordUrl' => 'https://teamo.test/reset-password',
        ])->render();

        $this->assertStringContainsString('Confirmer mon adresse e-mail', $verification);
        $this->assertStringContainsString('L’équipe Teamo', $verification);
        $this->assertStringContainsString('Définir mon mot de passe', $welcome);
        $this->assertStringContainsString('L’équipe Teamo', $welcome);
    }

    /**
     * @return array{name: string, email: string, phone: string, password: string, password_confirmation: string}
     */
    private function payload(): array
    {
        return [
            'name' => 'Nouvel Employé',
            'email' => 'nouvel.employe@example.com',
            'phone' => '0123456789',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];
    }
}
