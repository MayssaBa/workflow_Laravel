<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    /**
     * Voir la liste des tÃ¢ches.
     */
    public function viewAny(User $user): bool
    {
        return $user->isManager() || $user->isEmployee();
    }

    /**
     * Consulter une tÃ¢che.
     */
    public function view(User $user, Task $task): bool
    {
        // Le manager peut consulter toutes les tÃ¢ches.
        if ($user->isManager()) {
            return true;
        }

        // L'employÃ© peut consulter uniquement ses propres tÃ¢ches.
        return $user->isEmployee()
            && $task->assigned_to === $user->id;
    }

    /**
     * CrÃ©er une tÃ¢che.
     */
    public function create(User $user): bool
    {
        return $user->isManager();
    }

    /**
     * Modifier les informations gÃ©nÃ©rales d'une tÃ¢che.
     * Seul le manager peut le faire.
     */
    public function update(User $user, Task $task): bool
    {
        return $user->isManager();
    }

    /**
     * Modifier uniquement le statut d'une tâche.
     */
    public function updateStatus(User $user, Task $task): bool
    {
        if ($user->isAdmin()) {
            return false;
        }

        $task->loadMissing('project');

        if ($user->isManager()) {
            return $user->id === $task->project?->manager_id;
        }

        return $user->isEmployee() && $task->assigned_to === $user->id;
    }

    /**
     * Suppression dÃ©finitive.
     */
    public function forceDelete(User $user, Task $task): bool
    {
        return false;
    }
}
