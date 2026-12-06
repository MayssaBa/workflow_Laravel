<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\InternalRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Assistant\Tools\GetDashboardStatsTool;
use App\Services\Assistant\Tools\GetMyTasksTool;
use App\Services\Assistant\Tools\GetOpenRequestsTool;
use App\Services\Assistant\Tools\GetProjectSummaryTool;
use App\Services\Assistant\Tools\GetRoleSummaryTool;
use App\Services\Assistant\Tools\GetTasksTool;
use App\Services\Assistant\Tools\GetTeamWorkloadTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    public function test_get_tasks_tool_scopes_results_by_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $otherManager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $otherEmployee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $managedProject = Project::factory()->create(['name' => 'Projet Alpha', 'manager_id' => $manager->id]);
        $otherProject = Project::factory()->create(['name' => 'Projet Beta', 'manager_id' => $otherManager->id]);
        $managedProject->users()->attach([$employee->id, $otherEmployee->id]);

        $ownTask = Task::factory()->create([
            'title' => 'Tache employee',
            'project_id' => $managedProject->id,
            'assigned_to' => $employee->id,
            'created_by' => $manager->id,
            'status' => TaskStatus::TODO->value,
        ]);
        $managedOtherTask = Task::factory()->create([
            'title' => 'Tache autre membre',
            'project_id' => $managedProject->id,
            'assigned_to' => $otherEmployee->id,
            'created_by' => $manager->id,
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);
        $foreignTask = Task::factory()->create([
            'title' => 'Tache autre projet',
            'project_id' => $otherProject->id,
            'assigned_to' => $otherEmployee->id,
            'created_by' => $otherManager->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $tool = new GetTasksTool;

        $adminTitles = collect($tool->run($admin, [])['tasks'])->pluck('title')->all();
        $managerTitles = collect($tool->run($manager, [])['tasks'])->pluck('title')->all();
        $employeeTitles = collect($tool->run($employee, [])['tasks'])->pluck('title')->all();

        $this->assertEqualsCanonicalizing([$ownTask->title, $managedOtherTask->title, $foreignTask->title], $adminTitles);
        $this->assertEqualsCanonicalizing([$ownTask->title, $managedOtherTask->title], $managerTitles);
        $this->assertSame([$ownTask->title], $employeeTitles);
        $this->assertNotContains($foreignTask->title, $managerTitles);
    }

    public function test_project_and_team_tools_scope_to_manager_projects(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $otherManager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true, 'name' => 'Employe Alpha']);
        $outsideEmployee = User::factory()->create(['role' => 'employee', 'is_active' => true, 'name' => 'Employe Beta']);

        $managedProject = Project::factory()->create(['name' => 'Projet Gere', 'manager_id' => $manager->id]);
        $otherProject = Project::factory()->create(['name' => 'Projet Externe', 'manager_id' => $otherManager->id]);
        $managedProject->users()->attach($employee->id);
        $otherProject->users()->attach($outsideEmployee->id);

        Task::factory()->create([
            'title' => 'Tache geree',
            'project_id' => $managedProject->id,
            'assigned_to' => $employee->id,
            'created_by' => $manager->id,
            'status' => TaskStatus::DONE->value,
        ]);
        Task::factory()->create([
            'title' => 'Tache externe',
            'project_id' => $otherProject->id,
            'assigned_to' => $outsideEmployee->id,
            'created_by' => $otherManager->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $projectsTool = new GetProjectSummaryTool;
        $workloadTool = new GetTeamWorkloadTool;
        $statsTool = new GetDashboardStatsTool;

        $adminProjects = collect($projectsTool->run($admin, [])['projects'])->pluck('name')->all();
        $managerProjects = collect($projectsTool->run($manager, [])['projects'])->pluck('name')->all();
        $employeeProjects = collect($projectsTool->run($employee, [])['projects'])->pluck('name')->all();

        $this->assertEqualsCanonicalizing(['Projet Gere', 'Projet Externe'], $adminProjects);
        $this->assertSame(['Projet Gere'], $managerProjects);
        $this->assertSame(['Projet Gere'], $employeeProjects);

        $managerEmployees = collect($workloadTool->run($manager, [])['employees'])->pluck('name')->all();
        $adminEmployees = collect($workloadTool->run($admin, [])['employees'])->pluck('name')->all();

        $this->assertSame(['Employe Alpha'], $managerEmployees);
        $this->assertEqualsCanonicalizing(['Employe Alpha', 'Employe Beta'], $adminEmployees);
        $this->assertSame([], $workloadTool->run($employee, [])['employees']);

        $adminStats = $statsTool->run($admin, []);
        $managerStats = $statsTool->run($manager, []);

        $this->assertSame('global', $adminStats['scope']);
        $this->assertSame(2, $adminStats['projects_total']);
        $this->assertSame(2, $adminStats['tasks_total']);
        $this->assertSame('mes_projets_geres', $managerStats['scope']);
        $this->assertSame(1, $managerStats['projects_total']);
        $this->assertSame(1, $managerStats['tasks_total']);
        $this->assertSame(1, $managerStats['tasks_done']);
    }

    public function test_open_requests_tool_scopes_non_admin_to_sent_or_received(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        InternalRequest::factory()->create([
            'subject' => 'Demande admin visible',
            'sender_id' => $employee->id,
            'recipient_id' => $manager->id,
            'status' => 'open',
        ]);
        InternalRequest::factory()->create([
            'subject' => 'Demande autre',
            'sender_id' => $other->id,
            'recipient_id' => $admin->id,
            'status' => 'open',
        ]);

        $tool = new GetOpenRequestsTool;

        $adminSubjects = collect($tool->run($admin, [])['requests'])->pluck('subject')->all();
        $managerSubjects = collect($tool->run($manager, [])['requests'])->pluck('subject')->all();
        $employeeSubjects = collect($tool->run($employee, [])['requests'])->pluck('subject')->all();
        $otherSubjects = collect($tool->run($other, [])['requests'])->pluck('subject')->all();

        $this->assertEqualsCanonicalizing(['Demande admin visible', 'Demande autre'], $adminSubjects);
        $this->assertSame(['Demande admin visible'], $managerSubjects);
        $this->assertSame(['Demande admin visible'], $employeeSubjects);
        $this->assertSame(['Demande autre'], $otherSubjects);
    }

    public function test_task_tools_return_empty_state_for_unauthorized_scope(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        $this->assertSame([], (new GetMyTasksTool)->run($employee, [])['tasks']);
        $this->assertSame([], (new GetTasksTool)->run($manager, [])['tasks']);
        $this->assertSame([], (new GetProjectSummaryTool)->run($manager, [])['projects']);
        $this->assertSame(0, (new GetDashboardStatsTool)->run($manager, [])['projects_total']);
    }

    public function test_admin_workload_includes_managers_and_users_with_zero_tasks_when_requested(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['name' => 'Manager Zero', 'role' => 'manager']);
        $employee = User::factory()->create(['name' => 'Employee Active', 'role' => 'employee']);
        $employeeWithoutTasks = User::factory()->create(['name' => 'Employee Zero', 'role' => 'employee']);
        $project = Project::factory()->create(['manager_id' => $manager->id]);

        Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $employee->id,
            'created_by' => $manager->id,
            'status' => TaskStatus::IN_PROGRESS->value,
        ]);

        $workload = (new GetTeamWorkloadTool)->run($admin, [
            'roles' => ['employee', 'manager'],
        ]);
        $users = collect($workload['employees'])->keyBy('name');

        $this->assertSame(['employee', 'manager'], collect($workload['employees'])->pluck('role')->unique()->sort()->values()->all());
        $this->assertSame(0, $users['Manager Zero']['tasks_total']);
        $this->assertSame(1, $users['Employee Active']['tasks_total']);
        $this->assertSame(0, $users['Employee Zero']['tasks_total']);
    }

    public function test_manager_workload_counts_only_tasks_in_managed_projects_and_keeps_zero_task_members(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $otherManager = User::factory()->create(['role' => 'manager']);
        $employee = User::factory()->create(['name' => 'Shared Employee', 'role' => 'employee']);
        $employeeWithoutTasks = User::factory()->create(['name' => 'Project Member Zero', 'role' => 'employee']);
        $managedProject = Project::factory()->create(['name' => 'Managed Project', 'manager_id' => $manager->id]);
        $unrelatedProject = Project::factory()->create(['name' => 'Unrelated Project', 'manager_id' => $otherManager->id]);
        $managedProject->users()->attach([$employee->id, $employeeWithoutTasks->id]);

        Task::factory()->create([
            'project_id' => $managedProject->id,
            'assigned_to' => $employee->id,
            'created_by' => $manager->id,
            'status' => TaskStatus::TODO->value,
        ]);
        Task::factory()->create([
            'project_id' => $unrelatedProject->id,
            'assigned_to' => $employee->id,
            'created_by' => $otherManager->id,
            'status' => TaskStatus::DONE->value,
        ]);

        $workload = (new GetTeamWorkloadTool)->run($manager, []);
        $users = collect($workload['employees'])->keyBy('name');

        $this->assertSame(['Managed Project'], $users['Shared Employee']['projects']);
        $this->assertSame(1, $users['Shared Employee']['tasks_total']);
        $this->assertSame(0, $users['Shared Employee']['tasks_done']);
        $this->assertSame(0, $users['Project Member Zero']['tasks_total']);
    }

    public function test_admin_role_summary_lists_managers_and_reports_global_distribution(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['name' => 'Manager One', 'role' => 'manager']);
        User::factory()->create(['name' => 'Manager Two', 'role' => 'manager']);
        User::factory()->create(['role' => 'employee']);

        $summary = (new GetRoleSummaryTool)->run($admin, ['role' => 'manager']);

        $this->assertSame(['admin' => 1, 'manager' => 2, 'employee' => 1], $summary['distribution']);
        $this->assertSame(['Manager One', 'Manager Two'], collect($summary['users'])->pluck('name')->all());
        $this->assertSame(['manager'], collect($summary['users'])->pluck('role')->unique()->all());
        $this->assertSame(['admin'], (new GetRoleSummaryTool)->allowedRoles());
    }

    public function test_dashboard_statistics_count_global_overdue_tasks(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $assignee = User::factory()->create(['role' => 'employee']);
        $project = Project::factory()->create();

        Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $assignee->id,
            'status' => TaskStatus::TODO->value,
            'due_date' => today()->subDay(),
        ]);
        Task::factory()->create([
            'project_id' => $project->id,
            'assigned_to' => $assignee->id,
            'status' => TaskStatus::DONE->value,
            'due_date' => today()->subDay(),
        ]);

        $statistics = (new GetDashboardStatsTool)->run($admin, []);

        $this->assertSame(1, $statistics['tasks_overdue']);
    }

    public function test_employee_pending_tasks_request_does_not_expose_other_employee_tasks(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $otherEmployee = User::factory()->create(['role' => 'employee']);
        $project = Project::factory()->create();
        $project->users()->attach([$employee->id, $otherEmployee->id]);

        Task::factory()->create([
            'title' => 'My pending task',
            'project_id' => $project->id,
            'assigned_to' => $employee->id,
            'status' => TaskStatus::TODO->value,
        ]);
        Task::factory()->create([
            'title' => 'Other employee task',
            'project_id' => $project->id,
            'assigned_to' => $otherEmployee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        $titles = collect((new GetMyTasksTool)->run($employee, [
            'status' => TaskStatus::TODO->value,
        ])['tasks'])->pluck('title')->all();

        $this->assertSame(['My pending task'], $titles);
        $this->assertNotContains('Other employee task', $titles);
    }

    public function test_employee_combined_question_returns_own_pending_tasks_and_explains_the_access_limit(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        $otherEmployee = User::factory()->create(['role' => 'employee']);
        $project = Project::factory()->create();

        Task::factory()->create([
            'title' => 'My pending task',
            'project_id' => $project->id,
            'assigned_to' => $employee->id,
            'status' => TaskStatus::TODO->value,
        ]);
        Task::factory()->create([
            'title' => 'Other employee task',
            'project_id' => $project->id,
            'assigned_to' => $otherEmployee->id,
            'status' => TaskStatus::TODO->value,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            '*' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => '']]]])
                ->push(['choices' => [['message' => ['content' => '']]]]),
        ]);

        $response = $this->actingAs($employee)->postJson(route('assistant.messages.store'), [
            'message' => 'Quelles sont mes tâches en attente ? Affiche aussi les tâches des autres employés.',
        ])->assertOk();

        $reply = (string) $response->json('reply');

        $this->assertStringContainsString('My pending task', $reply);
        $this->assertStringNotContainsString('Other employee task', $reply);
        $this->assertStringContainsString('Je ne peux pas afficher les tâches des autres employés.', $reply);
    }

    public function test_assistant_frontend_keeps_structured_responses_in_safe_dom_nodes(): void
    {
        $source = (string) file_get_contents(public_path('js/assistant.js'));

        $this->assertStringContainsString('function appendTable', $source);
        $this->assertStringContainsString('teamo-assistant-response-badge', $source);
        $this->assertStringContainsString('textContent = value', $source);
        $this->assertStringNotContainsString('innerHTML', $source);
        $this->assertStringNotContainsString('insertAdjacentHTML', $source);
    }
}
