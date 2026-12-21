<?php

namespace App\Enums;

/** Kết quả chấm một test case trong lần chạy. Chưa chạy thì để trống, không phải một giá trị. */
enum TestOutcome: string
{
    case Pass = 'pass';
    case Fail = 'fail';
    case Blocked = 'blocked';
    case Skipped = 'skipped';

    /** Ô "Kết quả" của execution_report.md: "✅ PASS", "⚠️ BLOCKED" */
    public static function fromCell(string $cell): ?self
    {
        return preg_match('/\b(PASS|FAIL|BLOCKED|SKIPPED)(?:ED)?\b/iu', $cell, $m) ? self::from(strtolower($m[1])) : null;
    }
}
