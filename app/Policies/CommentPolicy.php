<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Task;
use App\Models\User;

class CommentPolicy
{
    public function create(User $user, Task $task): bool
    {
        $task->loadMissing('project');

        if ($user->isManager()) {
            return $user->id === $task->project?->manager_id;
        }

        return $user->isEmployee() && $user->id === $task->assigned_to;
    }

    public function delete(User $user, Comment $comment): bool
    {
        $comment->loadMissing('task.project');

        if ($user->id === $comment->user_id) {
            return true;
        }

        return $user->isManager() && $user->id === $comment->task?->project?->manager_id;
    }
}
