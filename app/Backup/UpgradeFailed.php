<?php

namespace App\Backup;

use RuntimeException;
use Throwable;

/** Nâng cấp hỏng. backup: bản sao lưu ngay trước đó, null khi chưa sao lưu được (chưa đổi gì). */
class UpgradeFailed extends RuntimeException
{
    public function __construct(Throwable $cause, public readonly ?string $backup)
    {
        parent::__construct($cause->getMessage(), previous: $cause);
    }
}
