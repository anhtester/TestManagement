<?php

namespace App\Enums;

/** Bốn kết quả retest của repo skills (skills-bug-reporter). */
enum RetestResult: string
{
    case Fixed = 'fixed';
    case NotFixed = 'not_fixed';
    case Partial = 'partial';
    case CannotVerify = 'cannot_verify';

    public static function fromCell(string $cell): ?self
    {
        return preg_match('/\b(NOT_FIXED|FIXED|PARTIAL|CANNOT_VERIFY)\b/i', $cell, $m) ? self::from(strtolower($m[1])) : null;
    }
}
