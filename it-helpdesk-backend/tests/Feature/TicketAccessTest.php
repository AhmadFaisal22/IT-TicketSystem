<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketAccessTest extends TestCase
{
    use RefreshDatabase;

    private Department $sales;
    private Department $it;
    private User $requester;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->sales = Department::create(['name' => 'Sales', 'name_zh' => '销售']);
        $this->it = Department::create(['name' => 'IT', 'name_zh' => '信息技术']);
        $this->requester = User::factory()->create(['role' => 'user', 'department_id' => $this->sales->id]);
        $this->staff = User::factory()->create(['role' => 'it_staff', 'department_id' => $this->sales->id]);
    }

    private function payload(array $values = []): array
    {
        return $values + [
            'title' => 'Printer', 'description' => 'No paper', 'priority' => 'low',
            'assigned_to' => (string) $this->staff->id,
        ];
    }

    public function test_only_admins_can_change_departments_and_sla_policies(): void
    {
        $dept = ['name' => 'Facilities', 'name_zh' => '设施'];
        $sla = ['priority' => 'low', 'response_hours' => 3, 'resolution_hours' => 12];
        $policy = SlaPolicy::create($sla);

        foreach ([$this->requester, $this->staff] as $actor) {
            Sanctum::actingAs($actor);
            $this->getJson('/api/departments')->assertOk();
            $this->getJson('/api/sla-policies')->assertOk();
            $this->postJson('/api/departments', $dept)->assertForbidden();
            $this->putJson('/api/departments/'.$this->it->id, $dept)->assertForbidden();
            $this->deleteJson('/api/departments/'.$this->it->id)->assertForbidden();
            $this->postJson('/api/sla-policies', $sla)->assertForbidden();
            $this->deleteJson('/api/sla-policies/'.$policy->id)->assertForbidden();
        }

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $id = $this->postJson('/api/departments', $dept)->assertCreated()->json('id');
        $this->putJson('/api/departments/'.$id, ['name' => 'Building'])->assertOk();
        $this->deleteJson('/api/departments/'.$id)->assertNoContent();
        $this->postJson('/api/sla-policies', $sla)->assertCreated();
        $this->deleteJson('/api/sla-policies/'.$policy->id)->assertNoContent();
    }

    public function test_requester_uses_profile_department_and_cannot_override_it(): void
    {
        Sanctum::actingAs($this->requester);
        $this->postJson('/api/tickets', $this->payload(['department_id' => $this->it->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->assertDatabaseCount('tickets', 0);
        $this->postJson('/api/tickets', $this->payload())->assertCreated()
            ->assertJsonPath('department_id', $this->sales->id);
        Notification::assertSentTo($this->staff, TicketCreated::class);
        $this->sales->update(['active' => false]);
        $this->postJson('/api/tickets', $this->payload())->assertUnprocessable()
            ->assertJsonValidationErrors('department_id');
    }

    public function test_unrelated_profile_edits_preserve_department_unless_admin_explicitly_clears_it(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $profile = ['name' => 'New name', 'email' => $this->requester->email, 'role' => 'user'];
        $url = "/api/users/{$this->requester->id}";
        $this->putJson($url, $profile)->assertOk()->assertJsonPath('department_id', $this->sales->id);
        $this->putJson($url, $profile + ['department_id' => null])->assertOk()->assertJsonPath('department_id', null);
    }

    public function test_unassigned_profile_can_select_an_active_department_only_once(): void
    {
        $user = User::factory()->create(['role' => 'user', 'microsoft_id' => 'new-account', 'department_id' => null]);
        Sanctum::actingAs($user);
        $this->postJson('/api/tickets', $this->payload(['department_id' => $this->sales->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->it->update(['active' => false]);
        $this->patchJson('/api/auth/department', ['department_id' => $this->it->id])->assertUnprocessable();
        $this->patchJson('/api/auth/department', ['department_id' => $this->sales->id])->assertOk();
        $this->it->update(['active' => true]);
        $this->patchJson('/api/auth/department', ['department_id' => $this->it->id])->assertConflict();
        $this->assertSame($this->sales->id, $user->fresh()->department_id);
        $this->postJson('/api/tickets', $this->payload())->assertCreated();
    }

    public function test_picker_creation_and_reassignment_use_the_same_active_roles(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => null]);
        $member = User::factory()->create(['role' => 'user', 'department_id' => $this->it->id]);
        $disabled = User::factory()->create(['role' => 'it_staff', 'active' => false, 'department_id' => $this->it->id]);
        Sanctum::actingAs($this->staff);
        $ids = $this->getJson('/api/users/it-staff')->assertOk()->collect()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->staff->id, $admin->id], $ids);

        $request = $this->payload(['department_id' => $this->it->id]);
        $id = $this->postJson('/api/tickets', $request)->assertCreated()->json('id');
        $url = "/api/tickets/{$id}/assign";
        foreach ([$member, $disabled] as $invalid) {
            $this->postJson('/api/tickets', ['assigned_to' => $invalid->id] + $request)
                ->assertUnprocessable()->assertJsonValidationErrors('assigned_to');
            $this->patchJson($url, ['assigned_to' => $invalid->id])->assertUnprocessable();
        }
        $this->assertSame($this->staff->id, Ticket::findOrFail($id)->assigned_to);
        $this->patchJson($url, ['assigned_to' => (string) $admin->id])->assertOk()->assertJsonPath('assigned_to', $admin->id);
        $this->patchJson($url, [])->assertUnprocessable();
        $this->patchJson($url, ['assigned_to' => null])->assertOk()->assertJsonPath('assigned_to', null);
    }
}
