<?php

namespace App\Services\Assistant\Tools;

use App\Models\User;

class GetRoleSummaryTool implements AssistantTool
{
    public function name(): string
    {
        return 'get_role_summary';
    }

    public function description(): string
    {
        return 'Answers read-only role-management questions for an administrator: counts administrators, managers and employees, and lists users by role. It never changes roles.';
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'role' => [
                    'type' => 'string',
                    'description' => 'Optional role to list: admin, manager, or employee.',
                    'enum' => ['admin', 'manager', 'employee'],
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'string', 'in:admin,manager,employee'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function allowedRoles(): array
    {
        return ['admin'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(User $user, array $arguments): array
    {
        $role = $arguments['role'] ?? null;
        $query = User::query()
            ->select(['id', 'name', 'role'])
            ->whereIn('role', ['admin', 'manager', 'employee'])
            ->orderBy('name');

        if (is_string($role) && $role !== '') {
            $query->where('role', $role);
        }

        return [
            'distribution' => [
                'admin' => User::where('role', 'admin')->count(),
                'manager' => User::where('role', 'manager')->count(),
                'employee' => User::where('role', 'employee')->count(),
            ],
            'users' => $query->get()
                ->map(fn (User $listedUser): array => [
                    'name' => $listedUser->name,
                    'role' => $listedUser->role,
                ])
                ->values()
                ->all(),
        ];
    }
}
