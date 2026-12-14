<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewComment;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\SlaBreached;
use App\Notifications\TicketAssigned;
use App\Notifications\TicketCreated;
use App\Notifications\TicketReceived;
use App\Notifications\TicketStatusChanged;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QueuedNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_notification_class_is_queued(): void
    {
        $classes = [
            NewComment::class,
            ResetPasswordNotification::class,
            SlaBreached::class,
            TicketAssigned::class,
            TicketCreated::class,
            TicketReceived::class,
            TicketStatusChanged::class,
            VerifyEmailNotification::class,
        ];

        foreach ($classes as $class) {
            $this->assertContains(
                ShouldQueue::class,
                class_implements($class),
                "{$class} must implement ShouldQueue so mail is sent by the queue worker, not inside the HTTP request"
            );
        }
    }

    public function test_status_change_pushes_notification_to_queue_instead_of_sending_inline(): void
    {
        config(['queue.default' => 'database']);

        $creator = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'it_staff']);
        $department = Department::create(['name' => 'IT', 'name_zh' => 'IT部']);
        $ticket = Ticket::create([
            'title'         => 'Broken laptop',
            'description'   => 'It will not boot',
            'status'        => 'open',
            'priority'      => 'medium',
            'department_id' => $department->id,
            'created_by'    => $creator->id,
        ]);

        Sanctum::actingAs($staff);
        $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])
            ->assertOk();

        // One queued job per channel: database + mail
        $this->assertSame(2, DB::table('jobs')->count(), 'notification should be queued, not sent inline');
    }

    public function test_disabling_users_stops_pending_password_and_verification_emails(): void
    {
        Queue::fake();
        $verified = User::factory()->create(['active' => true, 'email_verified_at' => now()]);
        $pending = User::factory()->create(['active' => true, 'email_verified_at' => null]);
        $verified->sendPasswordResetNotification('test-token');
        $pending->notify(new VerifyEmailNotification('https://example.test/verify-email#token=test-token'));
        Queue::assertPushed(SendQueuedNotifications::class, 2);

        User::whereKey([$verified->id, $pending->id])->update(['active' => false]);
        $this->runQueuedNotifications();

        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_disabled_users_do_not_receive_previously_queued_mail_or_database_notifications(): void
    {
        Queue::fake();
        $ticket = $this->makeTicket();
        $comment = Comment::create([
            'ticket_id' => $ticket->id, 'user_id' => $ticket->created_by,
            'body' => 'My reply', 'is_internal' => false,
        ]);
        $ticket->creator->notify(new TicketReceived($ticket));
        $ticket->creator->notify(new TicketStatusChanged($ticket, 'open'));
        $ticket->assignee->notify(new TicketAssigned($ticket));
        $ticket->assignee->notify(new TicketCreated($ticket));
        $ticket->assignee->notify(new SlaBreached($ticket, 'response'));
        $ticket->assignee->notify(new NewComment($ticket, $comment));
        Queue::assertPushed(SendQueuedNotifications::class, 12);

        User::whereKey([$ticket->assigned_to, $ticket->created_by])->update(['active' => false]);
        $this->runQueuedNotifications();
        $this->assertDatabaseCount('notifications', 0);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_reassignment_and_role_changes_are_checked_again_at_delivery(): void
    {
        Queue::fake();
        $ticket = $this->makeTicket();
        $original = $ticket->assignee;
        $original->notify(new TicketAssigned($ticket));
        $admin = User::factory()->create(['active' => true, 'role' => 'admin']);
        $admin->notify(new SlaBreached($ticket, 'response'));
        $ticket->creator->notify(new TicketReceived($ticket));
        Queue::assertPushed(SendQueuedNotifications::class, 6);

        Ticket::whereKey($ticket->id)->update(['assigned_to' => null]);
        User::whereKey($admin->id)->update(['role' => 'user']);
        $this->runQueuedNotifications();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $ticket->created_by]);
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    private function runQueuedNotifications(): void
    {
        foreach (Queue::pushed(SendQueuedNotifications::class) as $job) {
            $job->handle(app(ChannelManager::class));
        }
    }

    private function makeTicket(): Ticket
    {
        return Ticket::create([
            'title' => 'Printer', 'description' => 'Offline', 'status' => 'open', 'priority' => 'medium',
            'department_id' => Department::create(['name' => 'IT', 'name_zh' => '信息技术'])->id,
            'created_by' => User::factory()->create(['role' => 'user'])->id,
            'assigned_to' => User::factory()->create(['role' => 'it_staff'])->id,
        ]);
    }
}
