<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class VerifyAccountEmail extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $verificationUrl,
        private readonly int $expiresInMinutes,
    ) {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your Asana Replica account')
            ->greeting('Hello,')
            ->line('Verify your email address to activate your account.')
            ->action('Verify email address', $this->verificationUrl)
            ->line("This one-time link expires in {$this->expiresInMinutes} minutes.");
    }
}
