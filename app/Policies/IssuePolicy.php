<?php

namespace App\Policies;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;

class IssuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isManager() || $user->isEmployee();
    }

    public function view(User $user, Issue $issue): bool
    {
        $issue->loadMissing('task.project');

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $user->id === $issue->task?->project?->manager_id;
        }

        return $user->isEmployee() && $user->id === $issue->user_id;
    }

    public function resolve(User $user, Issue $issue): bool
    {
        $issue->loadMissing('task.project');

        $status = $issue->status instanceof IssueStatus ? $issue->status->value : $issue->status;

        return $user->isManager()
            && $user->id === $issue->task?->project?->manager_id
            && in_array($status, IssueStatus::openValues(), true);
    }
}
