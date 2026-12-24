<?php

namespace App\Support;

/** Nới memory_limit cho riêng yêu cầu đang chạy khi việc sắp làm cần nhiều hơn mức của máy chủ */
class Memory
{
    /** Đọc kết quả automation, ghép report: file tới 100 MB nằm trong bộ nhớ vài bản cùng lúc */
    public const REPORT = 768 * 1024 * 1024;

    /** false: máy chủ không cho nới mà mức hiện tại thì thiếu */
    public static function reserve(int $bytes): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $need = memory_get_usage(true) + $bytes;

        return $limit < 0 || $limit >= $need || @ini_set('memory_limit', (string) $need) !== false;
    }
}
