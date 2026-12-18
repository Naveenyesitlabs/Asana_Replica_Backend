<?php

namespace App\Notifications;

use App\Services\Common\FrontendLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class VerifyAccountEmail extends Notification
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
        $links = FrontendLinks::forPage('/email-verification', [
            'email_verification_token' => $this->token,
            'flow' => 'registration',
        ]);

        return (new MailMessage)
            ->subject('Verify your Asana Replica account')
            ->greeting('Hello,')
            ->line('Verify your email address to activate your account.')
            ->action('Open verification page', $links['deployed'])
            ->line('Local frontend: [Open verification page]('.$links['local'].')')
            ->line("This one-time link expires in {$this->expiresInMinutes} minutes.");
    }
}
