<?php

namespace App\Enums;

/** Bộ trạng thái cố định, chuyển tự do; thứ tự khai là thứ tự cột Kanban (docs/PLAN.md mục 4.1). */
enum WorkItemStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case InReview = 'in_review';
    case Testing = 'testing';
    case Done = 'done';
    case Blocked = 'blocked';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
