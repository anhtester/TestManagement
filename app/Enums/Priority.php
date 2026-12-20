<?php

namespace App\Enums;

enum Priority: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public static function fromLabel(?string $label): ?self
    {
        return self::tryFrom(strtolower(trim((string) $label)));
    }
}
