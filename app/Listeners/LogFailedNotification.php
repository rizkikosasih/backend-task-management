<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Notifications\TaskAssignedNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class LogFailedNotification
{
    public function handle(NotificationFailed $event): void
    {
        $exception = $event->data['exception'] ?? null;
        $notifiableId = $event->notifiable instanceof Model ? $event->notifiable->getKey() : null;
        $taskId = $event->notification instanceof TaskAssignedNotification ? $event->notification->task->id : null;

        Log::channel('notifications')->error('Notification channel delivery failed', [
            'channel' => $event->channel,
            'notification' => $event->notification::class,
            'notifiable_type' => $event->notifiable::class,
            'notifiable_id' => $notifiableId,
            'task_id' => $taskId,
            'exception_class' => $exception instanceof Throwable ? $exception::class : null,
            'error_message' => $exception instanceof Throwable ? Str::limit($exception->getMessage(), 500) : null,
        ]);
    }
}
