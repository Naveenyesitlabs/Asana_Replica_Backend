<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Notifications\DatabaseNotification;

final class NotificationService
{
    public function list(User $user, array $filters): array
    {
        $this->ensureActive($user);

        $query = $user->notifications()->orderByDesc('id');
        $status = $filters['status'] ?? 'ALL';

        if ($status === 'UNREAD') {
            $query->whereNull('read_at');
        } elseif ($status === 'READ') {
            $query->whereNotNull('read_at');
        }

        $results = $query->paginate(
            (int) ($filters['per_page'] ?? 20),
            ['*'],
            'page',
            (int) ($filters['page'] ?? 1),
        );

        return [
            'notifications' => $results->getCollection()
                ->map(fn (DatabaseNotification $notification): array => $this->notificationData($notification))
                ->all(),
            'pagination' => [
                'current_page' => $results->currentPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
                'last_page' => $results->lastPage(),
            ],
        ];
    }

    public function unreadCount(User $user): int
    {
        $this->ensureActive($user);

        return $user->unreadNotifications()->count();
    }

    public function markAsRead(User $user, string $notificationId): array
    {
        $this->ensureActive($user);

        $notification = $user->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        return $this->notificationData($notification);
    }

    private function notificationData(DatabaseNotification $notification): array
    {
        return [
            'notification_id' => $notification->id,
            'type' => $notification->type,
            'data' => $notification->data,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    private function ensureActive(User $user): void
    {
        if ($user->account_status !== 'ACTIVE' || $user->email_verified_at === null) {
            throw new AuthorizationException('This account cannot access notifications.');
        }
    }
}
