<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Task;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskAssigned
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public ?int $assigneeId;

    public function __construct(
        public Task $task,
        ?int $assigneeId = null,
        public ?int $assignedById = null,
    ) {
        $this->assigneeId = $assigneeId ?? $task->assigned_to;
    }
}
