<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketNumberTest extends TestCase
{
    use RefreshDatabase;

    private function makeTicket(): Ticket
    {
        $department = Department::firstOrCreate(['name' => 'IT'], ['name_zh' => 'IT部']);
        $creator = User::factory()->create();

        return Ticket::create([
            'title'         => 'Test',
            'description'   => 'Test',
            'status'        => 'open',
            'priority'      => 'medium',
            'department_id' => $department->id,
            'created_by'    => $creator->id,
        ]);
    }

    public function test_ticket_number_is_derived_from_id(): void
    {
        $a = $this->makeTicket();
        $b = $this->makeTicket();

        $this->assertSame(sprintf('TKT-%05d', $a->id), $a->ticket_number);
        $this->assertSame(sprintf('TKT-%05d', $b->id), $b->ticket_number);
        $this->assertNotSame($a->ticket_number, $b->ticket_number);
        // Stored value matches the in-memory value (no stale temp placeholder).
        $this->assertDatabaseHas('tickets', ['id' => $b->id, 'ticket_number' => $b->ticket_number]);
    }

    public function test_ticket_number_is_not_reused_after_the_latest_is_deleted(): void
    {
        $this->makeTicket();
        $b = $this->makeTicket();
        $b->delete();
        $c = $this->makeTicket();

        $this->assertGreaterThan($b->id, $c->id);
        $this->assertNotSame($b->ticket_number, $c->ticket_number);
        $this->assertSame(sprintf('TKT-%05d', $c->id), $c->ticket_number);
    }
}
