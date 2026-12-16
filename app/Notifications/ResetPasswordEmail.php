<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ResetPasswordEmail extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $token,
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
            ->subject('Reset your Asana Replica password')
            ->greeting('Hello,')
            ->line('Use this one-time token to reset your password through the API:')
            ->line($this->token)
            ->line("This token expires in {$this->expiresInMinutes} minutes.")
            ->line('If you did not request a password reset, you can ignore this email.');
    }
}
