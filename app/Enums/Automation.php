<?php

namespace App\Enums;

/** Cột Automation của repo skills: Yes / Partial / No. */
enum Automation: string
{
    case Yes = 'yes';
    case Partial = 'partial';
    case No = 'no';

    public static function fromLabel(?string $label): ?self
    {
        return self::tryFrom(strtolower(trim((string) $label)));
    }
}
