<?php

namespace App\Notifications;

use App\Services\Common\FrontendLinks;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class VerifyEmailChangeEmail extends Notification
{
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
            'token' => $this->token,
            'flow' => 'email-change',
        ]);

        return (new MailMessage)
            ->subject('Verify your new email address')
            ->greeting('Hello,')
            ->line('Confirm this email address for your Asana Replica account.')
            ->action('Open verification page', $links['deployed'])
            ->line('Local frontend: [Open verification page]('.$links['local'].')')
            ->line("This one-time link expires in {$this->expiresInMinutes} minutes.");
    }
}
