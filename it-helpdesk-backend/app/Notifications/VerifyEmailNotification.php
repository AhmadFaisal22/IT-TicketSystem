<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $url) {}

    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(mixed $notifiable, string $channel): bool
    {
        $user = $notifiable->fresh();

        return $user?->active && $user->email_verified_at === null;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Finish Setting Up Your Account — IT HelpDesk')
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('Thanks for registering for the SEG Solar IT HelpDesk.')
            ->line('Open the link below to confirm your email address and choose your password.')
            ->action('Set Password', $this->url)
            ->line('This link expires in 60 minutes.')
            ->line('If you did not create an account, no action is required.');
    }
}
