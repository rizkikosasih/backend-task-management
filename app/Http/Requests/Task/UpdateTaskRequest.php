<?php

declare(strict_types=1);

namespace App\Http\Requests\Task;

use App\Models\Task;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $task = $this->route('task');
        $currentAssigneeId = $task instanceof Task ? $task->assigned_to : null;
        $incomingAssignee = $this->input('assigned_to');
        $isChangingAssignee = $this->exists('assigned_to')
            && $incomingAssignee !== null
            && (int) $incomingAssignee !== $currentAssigneeId;

        $assigneeExistsRule = $isChangingAssignee
            ? Rule::exists('users', 'id')->where('is_active', true)
            : Rule::exists('users', 'id');

        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'assigned_to' => ['nullable', 'integer', $assigneeExistsRule],
            'due_date' => ['nullable', 'date'],
        ];
    }
}
