<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TaskAssigned;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Support\Facades\Log;

class SendTaskAssignedNotification
{
    public function handle(TaskAssigned $event): void
    {
        $task = $event->task;
        $targetAssigneeId = $event->assigneeId ?? $task->assigned_to;

        if ($targetAssigneeId === null) {
            return;
        }

        if ($event->assignedById !== null && $targetAssigneeId === $event->assignedById) {
            return;
        }

        $task->loadMissing(['project:id,name', 'user:id,name,email']);
        $assignee = $task->user;

        if ($assignee === null || $assignee->id !== $targetAssigneeId) {
            Log::channel('notifications')->warning('Skipped task assigned notification dispatch due to missing assignee', [
                'task_id' => $task->id,
                'project_id' => $task->project_id,
                'assigned_to' => $targetAssigneeId,
            ]);

            return;
        }

        $assignee->notify(new TaskAssignedNotification($task, $targetAssigneeId, $event->assignedById));

        Log::channel('notifications')->info('Task assigned notification queued', [
            'task_id' => $task->id,
            'project_id' => $task->project_id,
            'assigned_to' => $assignee->id,
            'queue' => (string) config('queue.notification_queue', 'notifications'),
        ]);
    }
}
