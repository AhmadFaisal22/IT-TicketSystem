<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;

trait ChecksTicketRecipient
{
    public function via(User $notifiable): array
    {
        return $this->eligible($notifiable, $this->ticket) ? ['database', 'mail'] : [];
    }

    /** A user can be disabled, demoted or reassigned while delivery is queued. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        $recipient = $notifiable->fresh();
        $ticket = $this->ticket->fresh();

        return $recipient && $ticket && $this->eligible($recipient, $ticket);
    }

    private function eligible(User $user, Ticket $ticket): bool
    {
        if (!$user->active || !$user->can('view', $ticket)) {
            return false;
        }

        $creator = $ticket->created_by === $user->id;
        $assignee = $user->isItStaff() && $ticket->assigned_to === $user->id;

        return match (true) {
            $this instanceof TicketReceived, $this instanceof TicketStatusChanged => $creator,
            $this instanceof TicketCreated, $this instanceof TicketAssigned => $assignee,
            $this instanceof SlaBreached => $user->isAdmin() || $assignee,
            $this instanceof NewComment => !$this->comment->is_internal && ($creator || $assignee),
            default => false,
        };
    }
}
