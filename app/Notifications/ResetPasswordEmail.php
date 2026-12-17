<?php

namespace App\Notifications;

use App\Services\Common\FrontendLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ResetPasswordEmail extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly string $email,
        private readonly int $expiresInMinutes,
    ) {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $links = FrontendLinks::forPage('/reset-password', [
            'email' => $this->email,
            'token' => $this->token,
        ]);

        return (new MailMessage)
            ->subject('Reset your Asana Replica password')
            ->greeting('Hello,')
            ->line('Open the reset password page:')
            ->action('Reset password', $links['deployed'])
            ->line('Local frontend: [Open reset page]('.$links['local'].')')
            ->line("This token expires in {$this->expiresInMinutes} minutes.")
            ->line('If you did not request a password reset, you can ignore this email.');
    }
}
