<?php

namespace App\Models;

use App\Enums\IssueStatus;
use Database\Factories\IssueFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Issue extends Model
{
    /** @use HasFactory<IssueFactory> */
    use HasFactory;

    protected $fillable = [
        'task_id',
        'user_id',
        'description',
        'status',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    /** @return Attribute<IssueStatus|string|null, IssueStatus|string|null> */
    protected function status(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value): IssueStatus|string|null {
                if ($value instanceof IssueStatus || $value === null) {
                    return $value;
                }

                $status = IssueStatus::tryFrom((string) $value);

                return $status ?? (string) $value;
            },
            set: fn (IssueStatus|string|null $value): ?string => $value instanceof IssueStatus ? $value->value : $value,
        );
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->reporter();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isOpen(): bool
    {
        $status = $this->status;

        return $status === IssueStatus::OPEN
            || $status === 'open'
            || $status === 'pending';
    }
}
