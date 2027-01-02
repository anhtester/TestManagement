<?php

namespace App\Enums;

/** Trạng thái AMB trong repo skills: ❓ chờ trả lời · ✅ đã trả lời · ⏭️ bỏ qua. */
enum NoteStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Skipped = 'skipped';

    /** Ô không có ký hiệu nào thì coi là chưa trả lời; chữ gốc vẫn giữ ở status_note */
    public static function fromCell(string $cell): self
    {
        return match (true) {
            str_contains($cell, '✅') => self::Answered,
            str_contains($cell, '⏭') => self::Skipped,
            str_contains($cell, '❓') => self::Open, // chữ phía sau là ghi chú
            // Excel, CSV ghi bằng chữ: "Answered", "Skipped kèm ghi chú…"
            default => self::tryFrom(strtolower((string) preg_replace('/^\W*(\w+).*$/su', '$1', $cell))) ?? self::Open,
        };
    }
}
