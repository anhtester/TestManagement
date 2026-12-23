<?php

namespace App\Backup;

use RuntimeException;
use Throwable;

/** Khôi phục hỏng. rolledBack: dữ liệu đã trở về như trước khi khôi phục; không thì hệ thống dừng ở trang báo lỗi. */
class RestoreFailed extends RuntimeException
{
    public function __construct(Throwable $cause, public readonly bool $rolledBack)
    {
        parent::__construct($cause->getMessage(), previous: $cause);
    }
}
