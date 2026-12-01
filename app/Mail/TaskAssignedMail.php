<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Task;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TaskAssignedMail extends Mailable
{
    public function __construct(
        public readonly Task $task,
        public readonly User $assignee,
        public readonly string $taskUrl,
        public readonly ?string $assignedByName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: sprintf(
                '[%s] Penugasan Tugas: %s',
                (string) config('app.name', 'Task Management'),
                $this->task->title,
            ),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.task-assigned',
            text: 'emails.task-assigned-text',
            with: [
                'task' => $this->task,
                'assignee' => $this->assignee,
                'projectName' => $this->task->project->name ?? '-',
                'statusLabel' => $this->task->status->value,
                'dueDateLabel' => $this->task->due_date ?? '-',
                'assignedByName' => $this->assignedByName ?? 'Admin Proyek',
                'taskUrl' => $this->taskUrl,
            ],
        );
    }
}
