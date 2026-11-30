<?php

namespace App\Enums;

enum IssueStatus: string
{
    case OPEN = 'open';
    case RESOLVED = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Ouvert',
            self::RESOLVED => 'Résolu',
        };
    }

    /** @return array<int, string> */
    public static function openValues(): array
    {
        return [self::OPEN->value, 'pending'];
    }
}
