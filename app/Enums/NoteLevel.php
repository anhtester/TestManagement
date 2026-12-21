<?php

namespace App\Enums;

/** Mức độ của AMB. Quy ước repo skills có 🔴 High · 🟡 Medium · 🟢 Low; tài liệu thật dùng thêm 🟠 ở giữa High và Medium. */
enum NoteLevel: string
{
    case High = 'high';
    case Elevated = 'elevated';
    case Medium = 'medium';
    case Low = 'low';

    public static function fromCell(string $cell): ?self
    {
        return match (true) {
            str_contains($cell, '🔴') => self::High,
            str_contains($cell, '🟠') => self::Elevated,
            str_contains($cell, '🟡') => self::Medium,
            str_contains($cell, '🟢') => self::Low,
            default => self::tryFrom(strtolower(trim($cell))),
        };
    }
}
