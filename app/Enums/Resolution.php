<?php

namespace App\Enums;

/** Kết luận xử lý bug (docs/PLAN.md mục 11.1, câu 9). Trạng thái thì dùng chung với mọi ticket. */
enum Resolution: string
{
    case Fixed = 'fixed';
    case WontFix = 'wont_fix';
    case Duplicate = 'duplicate';
    case CannotReproduce = 'cannot_reproduce';
    case NotABug = 'not_a_bug';
}
