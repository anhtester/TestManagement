<?php

namespace App\Enums;

enum RiskLevel: string
{
    case Critical = 'critical'; // có trong file thật của repo skills
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public static function fromLabel(?string $label): ?self
    {
        return self::tryFrom(strtolower(trim((string) $label)));
    }
}
