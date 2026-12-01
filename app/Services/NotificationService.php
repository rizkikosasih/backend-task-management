<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Notifications\DatabaseNotification;

class NotificationService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{paginator: CursorPaginator<int, DatabaseNotification>, unread_count: int}
     */
    public function getNotifications(User $user, array $filters): array
    {
        $unreadOnly = (bool) ($filters['unread_only'] ?? false);
        $perPage = (int) ($filters['per_page'] ?? 15);
        $cursor = isset($filters['cursor']) && is_string($filters['cursor']) && $filters['cursor'] !== ''
            ? $filters['cursor']
            : null;

        /** @var CursorPaginator<int, DatabaseNotification> $paginator */
        $paginator = $user->notifications()
            ->select(['id', 'type', 'data', 'read_at', 'created_at'])
            ->when($unreadOnly, static fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($perPage, ['id', 'type', 'data', 'read_at', 'created_at'], 'cursor', $cursor);

        return [
            'paginator' => $paginator,
            'unread_count' => $user->unreadNotifications()->count(),
        ];
    }

    public function markAsRead(User $user, string $notificationId): DatabaseNotification
    {
        /** @var DatabaseNotification $notification */
        $notification = DatabaseNotification::query()
            ->select(['id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'read_at', 'created_at'])
            ->findOrFail($notificationId);

        if (
            $notification->notifiable_type !== $user->getMorphClass()
            || (int) $notification->notifiable_id !== $user->id
        ) {
            throw new AuthorizationException('You are not authorized to access this notification.');
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return $notification;
    }

    public function markAllAsRead(User $user): int
    {
        return (int) $user->unreadNotifications()->update([
            'read_at' => now(),
        ]);
    }
}
