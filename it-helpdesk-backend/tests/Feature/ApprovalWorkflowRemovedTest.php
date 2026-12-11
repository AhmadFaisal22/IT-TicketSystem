<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The department approval chain was removed: tickets go straight to the IT
 * queue, and the approval endpoints, tables and ticket statuses are gone.
 */
class ApprovalWorkflowRemovedTest extends TestCase
{
    use RefreshDatabase;

    private Department $it;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->it    = Department::create(['name' => 'IT', 'name_zh' => 'IT部']);
        $this->admin = User::factory()->create(['role' => 'admin', 'department_id' => $this->it->id]);
    }

    private function ticket(array $attrs = []): Ticket
    {
        return Ticket::create(array_merge([
            'title'         => 'Printer is down',
            'description'   => 'desc',
            'status'        => 'open',
            'priority'      => 'medium',
            'department_id' => $this->it->id,
            'created_by'    => $this->admin->id,
            'assigned_to'   => $this->admin->id,
        ], $attrs));
    }

    public function test_approval_level_endpoints_no_longer_exist(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/approval-levels')->assertNotFound();
        $this->postJson('/api/approval-levels', ['name' => 'Head'])->assertNotFound();
    }

    public function test_ticket_approve_and_reject_endpoints_no_longer_exist(): void
    {
        Sanctum::actingAs($this->admin);
        $ticket = $this->ticket();

        $this->postJson("/api/tickets/{$ticket->id}/approve")->assertNotFound();
        $this->postJson("/api/tickets/{$ticket->id}/reject", ['notes' => 'no'])->assertNotFound();
    }

    public function test_approval_tables_are_dropped(): void
    {
        $this->assertFalse(Schema::hasTable('ticket_approvals'));
        $this->assertFalse(Schema::hasTable('approval_levels'));
    }

    public function test_ticket_list_rejects_the_removed_statuses_as_filters(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/tickets?status=pending_approval')->assertStatus(422);
        $this->getJson('/api/tickets?status=rejected')->assertStatus(422);
    }

    public function test_new_ticket_goes_straight_to_the_it_queue(): void
    {
        Notification::fake();
        $sales     = Department::create(['name' => 'Sales', 'name_zh' => '销售部']);
        $requester = User::factory()->create(['role' => 'user', 'department_id' => $sales->id]);
        Sanctum::actingAs($requester);

        $response = $this->postJson('/api/tickets', [
            'title'         => 'Need a new laptop',
            'description'   => 'Mine is broken',
            'priority'      => 'medium',
            'department_id' => $sales->id,
            'assigned_to'   => $this->admin->id,
        ])->assertCreated();

        $this->assertSame('open', Ticket::find($response->json('id'))->status);
        Notification::assertSentTo($this->admin, TicketCreated::class);
    }

    public function test_ticket_detail_does_not_expose_approvals(): void
    {
        Sanctum::actingAs($this->admin);
        $ticket = $this->ticket();

        $this->getJson("/api/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonMissingPath('approvals');
    }

    public function test_migration_moves_tickets_out_of_the_removed_statuses(): void
    {
        // Undo just the removal migration (later migrations stay in place), which
        // brings back the schema that still had the approval workflow.
        $this->artisan('migrate:rollback', [
            '--path' => 'database/migrations/2026_12_11_000001_remove_approval_workflow.php',
        ])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('ticket_approvals'));

        $waiting  = $this->ticket();
        $rejected = $this->ticket();
        $working  = $this->ticket(['status' => 'in_progress']);
        DB::table('tickets')->where('id', $waiting->id)->update(['status' => 'pending_approval']);
        DB::table('tickets')->where('id', $rejected->id)->update(['status' => 'rejected', 'closed_at' => null]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame('open', $waiting->fresh()->status);
        $this->assertSame('closed', $rejected->fresh()->status);
        $this->assertNotNull($rejected->fresh()->closed_at);
        $this->assertSame('in_progress', $working->fresh()->status);
        $this->assertFalse(Schema::hasTable('ticket_approvals'));
    }
}
