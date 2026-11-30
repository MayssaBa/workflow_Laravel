<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\InternalRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_displays_request_counts_by_status_and_open_counter(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $sender = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $recipient = User::factory()->create(['role' => 'manager', 'is_active' => true]);

        InternalRequest::factory()->count(2)->for($sender, 'sender')->for($recipient, 'recipient')->create([
            'status' => RequestStatus::OPEN,
        ]);
        InternalRequest::factory()->count(3)->for($sender, 'sender')->for($recipient, 'recipient')->create([
            'status' => RequestStatus::ANSWERED,
        ]);
        InternalRequest::factory()->for($sender, 'sender')->for($recipient, 'recipient')->create([
            'status' => RequestStatus::CLOSED,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertViewIs('dashboard.admin');
        $response->assertViewHas('openRequests', 2);
        $response->assertViewHas('requestsByStatus', function ($requestsByStatus): bool {
            $counts = collect($requestsByStatus)->mapWithKeys(function ($row): array {
                $status = $row->status instanceof \BackedEnum ? $row->status->value : $row->status;

                return [$status => (int) $row->total];
            });

            return $counts->get(RequestStatus::OPEN->value) === 2
                && $counts->get(RequestStatus::ANSWERED->value) === 3
                && $counts->get(RequestStatus::CLOSED->value) === 1;
        });
        $response->assertSeeText(RequestStatus::OPEN->label());
        $response->assertSeeText(RequestStatus::ANSWERED->label());
        $response->assertSeeText(RequestStatus::CLOSED->label());
    }

    public function test_admin_dashboard_has_exact_counts_and_manager_table(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true, 'name' => 'Manager One']);
        $managerNoTask = User::factory()->create(['role' => 'manager', 'is_active' => true, 'name' => 'Manager Two']);
        User::factory()->create(['role' => 'employee', 'is_active' => true]);
        User::factory()->create(['role' => 'employee', 'is_active' => false]);

        $project = Project::factory()->for($manager, 'manager')->create();
        Project::factory()->for($managerNoTask, 'manager')->create();

        Task::factory()->for($project)->create(['status' => TaskStatus::DONE->value, 'due_date' => now()->addDay()]);
        Task::factory()->for($project)->create(['status' => TaskStatus::TODO->value, 'due_date' => now()->subDay()->toDateString()]);
        Task::factory()->for($project)->create(['status' => TaskStatus::TODO->value, 'due_date' => now()->addDay()]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertViewHas('counts', function ($counts): bool {
            return $counts['activeEmployees'] === 1
                && $counts['activeManagers'] === 2
                && $counts['activeProjects'] === 2
                && $counts['overdueTasks'] === 1;
        });
        $response->assertViewHas('managerRows', function ($rows): bool {
            $one = collect($rows)->firstWhere('name', 'Manager One');
            $two = collect($rows)->firstWhere('name', 'Manager Two');

            return $one['projects'] === 1
                && $one['tasks'] === 3
                && $one['completion_rate'] == 33.3
                && $one['overdue'] === 1
                && $two['tasks'] === 0
                && $two['completion_rate'] === null;
        });
    }

    public function test_admin_dashboard_period_invalid_defaults_and_unassigned_department(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $department = Department::factory()->create(['name' => 'IT']);
        $team = Team::factory()->for($department)->create(['name' => 'Team IT']);
        User::factory()->create(['role' => 'employee', 'is_active' => true, 'team_id' => $team->id]);
        User::factory()->create(['role' => 'employee', 'is_active' => true, 'team_id' => null]);

        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => 999]))
            ->assertOk()
            ->assertViewHas('period', 30);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertViewHas('employeesByDepartment', function ($rows): bool {
            $unassigned = collect($rows)->firstWhere('name', 'Non affecté');

            return $unassigned !== null && $unassigned['employees_count'] === 1;
        });
    }

    public function test_manager_and_employee_cannot_access_admin_dashboard_and_others_still_200(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $this->actingAs($manager)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($employee)->get(route('admin.dashboard'))->assertForbidden();

        $this->actingAs($manager)->get(route('manager.dashboard'))->assertOk();
        $this->actingAs($employee)->get(route('employee.dashboard'))->assertOk();
    }
}
