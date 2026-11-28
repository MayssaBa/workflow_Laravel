<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EmployeeDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_dashboard_returns_200_with_correct_counts(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->create();
        $project->users()->attach($employee);

        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'todo', 'due_date' => now()->addDay()]);
        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'in_progress', 'due_date' => now()->addDay()]);
        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'blocked', 'due_date' => now()->addDay()]);
        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'done', 'due_date' => now()->addDay(), 'completed_at' => now()]);

        $response = $this->actingAs($employee)->get(route('employee.dashboard'));

        $response->assertOk();
        $response->assertViewHas('counts', fn ($c) => $c['todo'] === 1 && $c['in_progress'] === 1 && $c['blocked'] === 1 && $c['done'] === 1);
    }

    public function test_overdue_definition_matches_manager(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->create();
        $project->users()->attach($employee);

        Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'todo',
            'due_date' => now()->subDay()->toDateString(),
        ]);
        Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'done',
            'due_date' => now()->subDay()->toDateString(),
            'completed_at' => now(),
        ]);

        $response = $this->actingAs($employee)->get(route('employee.dashboard'));

        $response->assertOk();
        $response->assertViewHas('counts', fn ($c) => $c['overdue'] === 1);
    }

    public function test_rates_and_average_are_exact_and_no_division_by_zero(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->create();
        $project->users()->attach($employee);

        $doneOnTime = Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'done',
            'due_date' => '2026-11-27',
            'created_at' => '2026-11-25 12:00:00',
            'completed_at' => '2026-11-27 12:00:00',
        ]);
        $doneLate = Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'done',
            'due_date' => '2026-11-26',
            'created_at' => '2026-11-24 12:00:00',
            'completed_at' => '2026-11-27 12:00:00',
        ]);
        Task::factory()->for($project)->for($employee, 'assignee')->create([
            'status' => 'todo',
            'due_date' => '2026-12-01',
            'created_at' => '2026-11-20 12:00:00',
        ]);

        $response = $this->actingAs($employee)->get(route('employee.dashboard', ['period' => 30]));
        $response->assertOk();
        $response->assertViewHas('productivity', function ($p): bool {
            return $p['completed'] === 2
                && $p['completion_rate'] == 66.7
                && $p['on_time_rate'] == 50.0
                && $p['average_completion_days'] == 2.5;
        });

        $emptyEmployee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $response2 = $this->actingAs($emptyEmployee)->get(route('employee.dashboard'));
        $response2->assertOk();
        $response2->assertViewHas('productivity', function ($p): bool {
            return $p['completed'] === 0
                && $p['completion_rate'] === null
                && $p['on_time_rate'] === null
                && $p['average_completion_days'] === null;
        });
        Carbon::setTestNow();
    }

    public function test_period_filter_valid_and_invalid_defaults_to_30(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $this->actingAs($employee)->get(route('employee.dashboard', ['period' => 7]))->assertOk()->assertViewHas('period', 7);
        $this->actingAs($employee)->get(route('employee.dashboard', ['period' => 30]))->assertOk()->assertViewHas('period', 30);
        $this->actingAs($employee)->get(route('employee.dashboard', ['period' => 90]))->assertOk()->assertViewHas('period', 90);
        $this->actingAs($employee)->get(route('employee.dashboard', ['period' => 999]))->assertOk()->assertViewHas('period', 30);
    }

    public function test_other_employee_tasks_not_in_counts_or_calendar(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->create();
        $project->users()->attach([$employee->id, $other->id]);

        Task::factory()->for($project)->for($employee, 'assignee')->create(['status' => 'todo', 'title' => 'Mine', 'due_date' => now()->addDays(2)->toDateString()]);
        Task::factory()->for($project)->for($other, 'assignee')->create(['status' => 'todo', 'title' => 'Theirs', 'due_date' => now()->addDays(2)->toDateString()]);

        $response = $this->actingAs($employee)->get(route('employee.dashboard'));
        $response->assertOk();
        $response->assertViewHas('counts', fn ($c) => $c['todo'] === 1);

        $calendar = $this->actingAs($employee)->getJson(route('dashboard.calendar', [
            'start' => now()->subDay()->toDateString(),
            'end' => now()->addDays(10)->toDateString(),
        ]));
        $calendar->assertOk();
        $this->assertCount(1, $calendar->json());
        $this->assertSame('Mine', $calendar->json('0.title'));
    }

    public function test_calendar_refuses_guest_and_inactive_user(): void
    {
        $this->getJson(route('dashboard.calendar', ['start' => now()->toDateString(), 'end' => now()->addDay()->toDateString()]))
            ->assertUnauthorized();

        $inactive = User::factory()->create(['role' => 'employee', 'is_active' => false]);
        $this->actingAs($inactive)->getJson(route('dashboard.calendar', ['start' => now()->toDateString(), 'end' => now()->addDay()->toDateString()]))
            ->assertRedirect(route('login'));
    }

    public function test_upcoming_deadlines_limited_to_5_and_sorted(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->create();
        $project->users()->attach($employee);

        for ($i = 6; $i >= 1; $i--) {
            Task::factory()->for($project)->for($employee, 'assignee')->create([
                'status' => 'todo',
                'title' => 'Task '.$i,
                'due_date' => now()->addDays($i)->toDateString(),
            ]);
        }

        $response = $this->actingAs($employee)->get(route('employee.dashboard'));
        $response->assertOk();
        $response->assertViewHas('upcomingDeadlines', function ($tasks): bool {
            return $tasks->count() === 5 && $tasks->first()->title === 'Task 1';
        });
    }

    public function test_recent_activity_is_only_mine_and_manager_admin_access(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $project = Project::factory()->create();
        $project->users()->attach([$employee->id, $other->id]);

        $taskMine = Task::factory()->for($project)->for($employee, 'assignee')->create(['title' => 'Mine Task']);
        $taskOther = Task::factory()->for($project)->for($other, 'assignee')->create(['title' => 'Other Task']);
        TaskHistory::factory()->for($taskMine)->create(['action' => 'created', 'field' => 'title', 'new_value' => 'Mine Task']);
        TaskHistory::factory()->for($taskOther)->create(['action' => 'created', 'field' => 'title', 'new_value' => 'Other Task']);

        $response = $this->actingAs($employee)->get(route('employee.dashboard'));
        $response->assertOk();
        $response->assertViewHas('recentActivity', function ($items): bool {
            $labels = collect($items)->pluck('label')->implode(' ');

            return str_contains($labels, 'Mine Task') && ! str_contains($labels, 'Other Task');
        });

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($manager)->get(route('employee.dashboard'))->assertForbidden();
        $this->actingAs($admin)->get(route('employee.dashboard'))->assertForbidden();
    }

    public function test_manager_and_admin_dashboards_still_return_200(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($manager)->get(route('manager.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    }
}
