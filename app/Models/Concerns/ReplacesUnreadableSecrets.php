<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Cột mã hoá bằng APP_KEY khác (bản sao lưu của máy chủ khác): nhập giá trị mới phải lưu đè được. Không có trait này thì Eloquent
 * giải mã giá trị cũ để so có đổi không, và dừng với lỗi 500.
 */
trait ReplacesUnreadableSecrets
{
    public function originalIsEquivalent($key)
    {
        try {
            return parent::originalIsEquivalent($key);
        } catch (DecryptException) {
            return false;
        }
    }
}
