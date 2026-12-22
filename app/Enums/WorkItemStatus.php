<?php

namespace App\Enums;

/**
 * Bộ trạng thái mặc định của mỗi dự án (docs/PLAN.md mục 4.1). Dự án đổi tên, màu, thứ tự, thêm, xoá được
 * (bảng ticket_statuses, App\WorkItems\Statuses); các khoá dưới đây vẫn nhận ở API, MCP và file nhập
 * kể cả khi dự án đã xoá trạng thái đó: quy về trạng thái đầu tiên cùng nhóm.
 */
enum WorkItemStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case InReview = 'in_review';
    case Testing = 'testing';
    case Done = 'done';
    case Blocked = 'blocked';

    /** Nhóm: todo = chưa làm, doing = đang làm, done = xong (đóng ticket, tính là bug đã đóng) */
    public const CATEGORIES = ['todo', 'doing', 'done'];

    /** Màu của .pill trong UI Kit, ngoài ra nhận #RRGGBB */
    public const COLORS = ['gray', 'blue', 'teal', 'green', 'purple', 'indigo', 'pink', 'orange', 'amber', 'red'];

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function category(): string
    {
        return match ($this) {
            self::Todo => 'todo',
            self::Done => 'done',
            default => 'doing',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Todo => 'gray',
            self::InProgress => 'blue',
            self::InReview => 'purple',
            self::Testing => 'amber',
            self::Done => 'teal',
            self::Blocked => 'red',
        };
    }

    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
