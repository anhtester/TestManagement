<?php

namespace App\Enums;

/** Mức ảnh hưởng của bug (🔴 🟠 🟡 🟢 trong BUG_*.md), độc lập với Priority. */
enum Severity: string
{
    case Critical = 'critical';
    case Major = 'major';
    case Minor = 'minor';
    case Trivial = 'trivial';

    public static function fromCell(string $cell): ?self
    {
        return preg_match('/\b(Critical|Major|Minor|Trivial)\b/i', $cell, $m) ? self::from(strtolower($m[1])) : null;
    }
}
