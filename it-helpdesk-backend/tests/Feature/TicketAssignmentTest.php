<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Notifications\TicketAssigned;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;
    private User $owner;
    private User $staff;
    private User $admin;
    private Ticket $ticket;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $department = Department::create(['name' => 'Sales', 'name_zh' => '销售']);
        $this->requester = User::factory()->create(['role' => 'user']);
        $this->owner = User::factory()->create(['role' => 'it_staff', 'name' => 'Alex']);
        $this->staff = User::factory()->create(['role' => 'it_staff', 'name' => 'Sam']);
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Taylor']);
        $this->ticket = Ticket::create([
            'title' => 'Printer', 'description' => 'Offline', 'department_id' => $department->id,
            'created_by' => $this->requester->id, 'assigned_to' => $this->owner->id,
        ]);
        $this->url = "/api/tickets/{$this->ticket->id}";
        Sanctum::actingAs($this->staff);
    }

    public function test_assignment_records_the_actor_and_both_owners_but_keeps_the_reason_internal(): void
    {
        $reason = "请检查交换机端口\n已排除打印机故障";
        $this->patchJson($this->url.'/assign', [
            'assigned_to' => $this->admin->id,
            'expected_assigned_to' => $this->owner->id,
            'reason' => "  $reason  ",
        ])->assertOk()->assertJsonPath('assignee.id', $this->admin->id)
            ->assertJsonPath('histories.0.user.id', $this->staff->id)
            ->assertJsonPath('histories.0.reason', $reason);

        $this->assertDatabaseHas('ticket_histories', [
            'ticket_id' => $this->ticket->id, 'user_id' => $this->staff->id,
            'field' => 'assigned_to', 'action' => 'assignee_changed',
            'old_assignee_id' => $this->owner->id, 'new_assignee_id' => $this->admin->id,
            'old_value' => 'Alex', 'new_value' => 'Taylor', 'reason' => $reason,
        ]);
        $this->assertNotNull($this->ticket->fresh()->first_response_at);
        $this->assertDatabaseCount('comments', 0);
        Notification::assertSentTo($this->admin, TicketAssigned::class);
        Notification::assertCount(1);

        $this->owner->update(['name' => 'Renamed', 'active' => false]);
        Sanctum::actingAs($this->admin);
        $this->getJson($this->url)->assertOk()->assertJsonPath('histories.0.reason', $reason)
            ->assertJsonPath('histories.0.old_value', 'Alex')->assertJsonPath('histories.0.new_value', 'Taylor');
        Sanctum::actingAs($this->requester);
        $this->getJson($this->url)->assertOk()->assertJsonPath('histories.0.action', 'assignee_changed')
            ->assertJsonMissingPath('histories.0.reason')->assertJsonMissingPath('histories.0.old_assignee_id')
            ->assertJsonMissingPath('histories.0.new_assignee_id');
    }

    public function test_no_op_unassignment_and_assignment_without_a_reason(): void
    {
        $url = $this->url.'/assign';
        $this->patchJson($url, ['assigned_to' => (string) $this->owner->id])->assertOk()->assertJsonCount(0, 'histories');
        $this->assertNull($this->ticket->fresh()->first_response_at);
        $this->patchJson($url, ['assigned_to' => null, 'reason' => 'Waiting for coverage'])
            ->assertOk()->assertJsonPath('histories.0.old_value', 'Alex')
            ->assertJsonPath('histories.0.new_value', null)->assertJsonPath('assignee', null);
        $this->patchJson($url, ['assigned_to' => null])->assertOk()->assertJsonCount(1, 'histories');
        Notification::assertNothingSent();

        Sanctum::actingAs($this->admin);
        $this->patchJson($url, ['assigned_to' => $this->staff->id, 'expected_assigned_to' => null])
            ->assertOk()->assertJsonCount(2, 'histories')->assertJsonPath('histories.1.old_value', null)
            ->assertJsonPath('histories.1.new_value', 'Sam')->assertJsonPath('histories.1.reason', null);
        Notification::assertSentTo($this->staff, TicketAssigned::class);
        Notification::assertCount(1);
    }

    public function test_invalid_unauthorized_and_stale_transfers_cannot_change_the_ticket(): void
    {
        $url = $this->url.'/assign';
        $payload = ['assigned_to' => $this->admin->id];
        foreach ([['invalid'], str_repeat('转', 501)] as $reason) {
            $this->patchJson($url, $payload + ['reason' => $reason])->assertUnprocessable()->assertJsonValidationErrors('reason');
        }
        foreach ([null, $this->staff->id] as $stale) {
            $this->patchJson($url, $payload + ['expected_assigned_to' => $stale])->assertConflict();
        }
        Sanctum::actingAs($this->requester);
        $this->patchJson($url, $payload)->assertForbidden();
        $this->assertSame($this->owner->id, $this->ticket->fresh()->assigned_to);
        $this->assertDatabaseCount('ticket_histories', 0);
        Notification::assertNothingSent();
    }

    public function test_a_history_write_failure_rolls_back_the_assignment(): void
    {
        TicketHistory::creating(static function () {
            throw new \RuntimeException('History write failed');
        });
        $this->patchJson($this->url.'/assign', ['assigned_to' => $this->admin->id])->assertServerError();
        $this->assertSame($this->owner->id, $this->ticket->fresh()->assigned_to);
        $this->assertNull($this->ticket->fresh()->first_response_at);
        $this->assertDatabaseCount('ticket_histories', 0);
        Notification::assertNothingSent();
    }
}
