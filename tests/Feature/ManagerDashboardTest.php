<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\InternalRequest;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ManagerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_dashboard_returns_200_with_exact_counts_and_no_other_manager_data(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $otherManager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $otherEmployee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $project = Project::factory()->for($manager, 'manager')->create(['name' => 'Mine']);
        $project->users()->attach($employee);
        $otherProject = Project::factory()->for($otherManager, 'manager')->create(['name' => 'Other']);
        $otherProject->users()->attach($otherEmployee);

        $myOverdue = Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'todo', 'due_date' => '2026-11-27']);
        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'blocked', 'due_date' => '2026-12-01']);
        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'done', 'completed_at' => '2026-11-20 12:00:00', 'due_date' => '2026-11-21']);
        Issue::factory()->for($myOverdue)->for($employee)->create(['status' => 'open']);
        InternalRequest::factory()->create(['sender_id' => $employee->id, 'recipient_id' => $manager->id, 'status' => RequestStatus::OPEN->value, 'subject' => 'Mine request']);

        $otherOverdue = Task::factory()->for($otherProject)->for($otherEmployee, 'assignee')->create(['status' => 'todo', 'due_date' => '2026-11-20']);
        Task::factory()->for($otherProject)->for($otherEmployee, 'assignee')->create(['status' => 'blocked']);
        Issue::factory()->for($otherOverdue)->for($otherEmployee)->create(['status' => 'open']);
        InternalRequest::factory()->create(['sender_id' => $otherEmployee->id, 'recipient_id' => $otherManager->id, 'status' => RequestStatus::OPEN->value, 'subject' => 'Other request']);

        $response = $this->actingAs($manager)->get(route('manager.dashboard', ['period' => 30]));
        $response->assertOk();
        $response->assertViewHas('counts', fn ($c) => $c['activeProjects'] === 1 && $c['overdueTasks'] === 1 && $c['blockedTasks'] === 1 && $c['openIssues'] === 1 && $c['openRequests'] === 1 && $c['completedInPeriod'] === 1);
        $response->assertDontSee('Other request');
        $response->assertDontSee('Other');

        $calendar = $this->actingAs($manager)->getJson(route('manager.dashboard.calendar', [
            'start' => '2026-11-01',
            'end' => '2026-12-31',
        ]));
        $calendar->assertOk();
        $titles = collect($calendar->json())->pluck('title')->all();
        $this->assertNotContains($otherOverdue->title, $titles);
        Carbon::setTestNow();
    }

    public function test_project_progress_exact_and_zero_division_safe(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->for($manager, 'manager')->create(['name' => 'Alpha']);
        $emptyProject = Project::factory()->for($manager, 'manager')->create(['name' => 'Empty']);
        $project->users()->attach($employee);

        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'done', 'completed_at' => now()]);
        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'todo']);
        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'todo']);

        $response = $this->actingAs($manager)->get(route('manager.dashboard'));
        $response->assertOk();
        $response->assertViewHas('projectProgress', function ($progress): bool {
            $alpha = collect($progress)->firstWhere('name', 'Alpha');
            $empty = collect($progress)->firstWhere('name', 'Empty');

            return $alpha['total'] === 3 && $alpha['completed'] === 1 && $alpha['percentage'] == 33.3
                && $empty['total'] === 0 && $empty['completed'] === 0 && $empty['percentage'] == 0.0;
        });
        $response->assertViewHas('indicators', fn ($i) => $i['completion_rate'] !== null);
    }

    public function test_invalid_period_defaults_to_30_and_calendar_access_control(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->actingAs($manager)->get(route('manager.dashboard', ['period' => 999]))->assertOk()->assertViewHas('period', 30);

        $this->app['auth']->forgetGuards();
        $this->getJson(route('manager.dashboard.calendar', ['start' => now()->toDateString(), 'end' => now()->addDay()->toDateString()]))->assertUnauthorized();
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $inactive = User::factory()->create(['role' => 'manager', 'is_active' => false]);
        $this->actingAs($employee)->getJson(route('manager.dashboard.calendar', ['start' => now()->toDateString(), 'end' => now()->addDay()->toDateString()]))->assertForbidden();
        $this->actingAs($admin)->getJson(route('manager.dashboard.calendar', ['start' => now()->toDateString(), 'end' => now()->addDay()->toDateString()]))->assertForbidden();
        $this->actingAs($inactive)->getJson(route('manager.dashboard.calendar', ['start' => now()->toDateString(), 'end' => now()->addDay()->toDateString()]))->assertRedirect(route('login'));
    }

    public function test_admin_and_employee_dashboards_still_return_200(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $this->actingAs($manager)->get(route('manager.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($employee)->get(route('employee.dashboard'))->assertOk();
    }

    public function test_employee_cannot_access_manager_dashboard(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $this->actingAs($employee)->get(route('manager.dashboard'))->assertForbidden();
    }

    public function test_admin_cannot_access_manager_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->get(route('manager.dashboard'))->assertForbidden();
    }
}
