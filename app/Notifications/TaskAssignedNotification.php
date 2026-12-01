<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Mail\TaskAssignedMail;
use App\Models\Task;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TaskAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 30;

    public function __construct(
        public Task $task,
        public int $targetAssigneeId,
        public ?int $assignedById = null,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        $connection = $this->resolveConnection();

        return [
            'database' => $connection,
            'mail' => $connection,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function viaQueues(): array
    {
        $queue = $this->resolveQueue();

        return [
            'database' => $queue,
            'mail' => $queue,
        ];
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $freshTask = $this->task->fresh(['project:id,name']);

        if (!$freshTask instanceof Task || $freshTask->assigned_to !== $this->targetAssigneeId) {
            Log::channel('notifications')->info('Skipped stale task assigned notification', [
                'channel' => $channel,
                'task_id' => $this->task->id,
                'project_id' => $this->task->project_id,
                'target_assignee_id' => $this->targetAssigneeId,
                'current_assignee_id' => $freshTask instanceof Task ? $freshTask->assigned_to : null,
            ]);

            return false;
        }

        $isRecipientActive = User::query()
            ->whereKey($this->targetAssigneeId)
            ->where('is_active', true)
            ->exists();

        if (!$isRecipientActive) {
            Log::channel('notifications')->info('Skipped task assigned notification for inactive user', [
                'channel' => $channel,
                'task_id' => $freshTask->id,
                'project_id' => $freshTask->project_id,
                'assigned_to' => $this->targetAssigneeId,
            ]);

            return false;
        }

        if ($channel === 'mail') {
            if (!$notifiable instanceof User || trim($notifiable->email) === '') {
                Log::channel('notifications')->warning('Skipped task assigned email due to missing recipient email', [
                    'task_id' => $freshTask->id,
                    'project_id' => $freshTask->project_id,
                    'assigned_to' => $this->targetAssigneeId,
                ]);

                return false;
            }
        }

        return true;
    }

    public function toMail(object $notifiable): TaskAssignedMail
    {
        /** @var User $assignee */
        $assignee = $notifiable;
        $freshTask = $this->task->fresh(['project:id,name']) ?? $this->task;
        $freshTask->loadMissing('project:id,name');

        return (new TaskAssignedMail(
            task: $freshTask,
            assignee: $assignee,
            taskUrl: $this->buildTaskUrl($freshTask),
            assignedByName: $this->resolveAssignedByName(),
        ))->to($assignee->email);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $freshTask = $this->task->fresh(['project:id,name']) ?? $this->task;
        $freshTask->loadMissing('project:id,name');
        $projectName = $freshTask->project->name ?? '-';

        return [
            'event' => 'task.assigned',
            'task_id' => $freshTask->id,
            'project_id' => $freshTask->project_id,
            'project_name' => $projectName,
            'task_title' => $freshTask->title,
            'task_status' => $freshTask->status->value,
            'due_date' => $freshTask->due_date,
            'assigned_by_id' => $this->assignedById,
            'assigned_by_name' => $this->resolveAssignedByName(),
            'task_url' => $this->buildTaskUrl($freshTask),
            'title' => 'Tugas Baru Didelegasikan',
            'message' => sprintf('Anda ditugaskan pada tugas "%s" di proyek "%s".', $freshTask->title, $projectName),
        ];
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('notifications')->error('Task assigned notification job failed permanently', [
            'task_id' => $this->task->id,
            'project_id' => $this->task->project_id,
            'assigned_to' => $this->targetAssigneeId,
            'queue' => $this->resolveQueue(),
            'connection' => $this->resolveConnection(),
            'exception_class' => $exception::class,
            'error_message' => Str::limit($exception->getMessage(), 500),
        ]);
    }

    protected function resolveConnection(): string
    {
        $configured = config('queue.notification_connection');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return (string) config('queue.default', 'database');
    }

    protected function resolveQueue(): string
    {
        return (string) config('queue.notification_queue', 'notifications');
    }

    protected function buildTaskUrl(Task $task): string
    {
        return rtrim((string) config('app.frontend_url', 'http://localhost:5101'), '/').'/projects/'.$task->project_id;
    }

    protected function resolveAssignedByName(): ?string
    {
        if ($this->assignedById === null) {
            return null;
        }

        return User::query()
            ->select(['id', 'name'])
            ->find($this->assignedById)
            ?->name;
    }
}
