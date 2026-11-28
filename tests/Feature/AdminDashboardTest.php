<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\InternalRequest;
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
}
