<?php

namespace App\Enums;

/** Trạng thái REQ trong repo skills: 🟢 Active · 🟡 Changed · 🔴 Deprecated · ⚪ / ❔ chưa kiểm chứng. */
enum RequirementStatus: string
{
    case Active = 'active';
    case Changed = 'changed';
    case Deprecated = 'deprecated';
    case Unverified = 'unverified';

    /** Chưa có test case cũng không tính là thiếu: đã gỡ, hoặc chưa kiểm chứng. Có test case rồi thì vẫn tính vào độ phủ. */
    public const EXCUSED = [self::Deprecated, self::Unverified];

    public static function fromCell(?string $cell): self
    {
        $cell = (string) $cell;

        return match (true) {
            str_contains($cell, '🔴') => self::Deprecated,
            str_contains($cell, '🟡') => self::Changed,
            str_contains($cell, '🟢') => self::Active,
            // Excel: gõ chữ thay cho ký hiệu
            default => self::tryFrom(strtolower(trim($cell))) ?? self::Unverified,
        };
    }

    public function emoji(): string
    {
        return match ($this) {
            self::Active => '🟢',
            self::Changed => '🟡',
            self::Deprecated => '🔴',
            self::Unverified => '⚪',
        };
    }
}
