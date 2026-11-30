<?php

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Issue>
 */
class IssueFactory extends Factory
{
    /** @var string */
    protected $model = Issue::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'user_id' => User::factory(),
            'description' => fake()->sentence(),
            'status' => IssueStatus::OPEN,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => IssueStatus::RESOLVED,
            'resolved_by' => User::factory(),
            'resolved_at' => now(),
        ]);
    }
}
