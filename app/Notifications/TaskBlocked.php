<?php

namespace App\Notifications;

use App\Models\Issue;
use App\Models\Task;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class TaskBlocked extends Notification
{
    use Queueable;

    public function __construct(public Task $task, public Issue $issue, public User $blockedBy) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'task_blocked',
            'title' => 'Tâche bloquée',
            'message' => sprintf(
                'La tâche « %s » a été bloquée par %s. %s',
                $this->task->title,
                $this->blockedBy->name,
                Str::limit((string) $this->issue->description, 120)
            ),
            'task_id' => $this->task->id,
            'task_title' => $this->task->title,
            'issue_id' => $this->issue->id,
            'url' => route('tasks.show', $this->task).'#task-issues',
        ];
    }
}
