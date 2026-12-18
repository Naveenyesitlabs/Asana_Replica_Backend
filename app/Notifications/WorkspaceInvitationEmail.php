<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class WorkspaceInvitationEmail extends Notification
{
    public function __construct(
        private readonly string $workspaceName,
        private readonly string $inviterName,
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
        $deployedLink = route('api.v1.workspaces.invite-member-link', [
            'token' => $this->token,
            'frontend' => 'deployed',
        ]);
        $localLink = route('api.v1.workspaces.invite-member-link', [
            'token' => $this->token,
            'frontend' => 'local',
        ]);

        return (new MailMessage)
            ->subject('Invitation to join '.$this->workspaceName)
            ->greeting('Hello,')
            ->line($this->inviterName.' invited you to join the '.$this->workspaceName.' workspace.')
            ->line('Click the link to join this workspace.')
            ->action('Join workspace', $deployedLink)
            ->line('Local frontend: [Join workspace]('.$localLink.')')
            ->line('This invitation expires in '.$this->expiresInMinutes.' minutes.');
    }
}
