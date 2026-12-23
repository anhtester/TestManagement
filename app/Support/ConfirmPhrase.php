<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Việc không quay lại được trên cả hệ thống (xoá sạch, khôi phục bản sao lưu): bắt gõ đúng một câu ngắn */
final class ConfirmPhrase
{
    /** @param  string  $key  nhóm chữ, có `.phrase` và `.confirm_wrong` */
    public static function check(Request $request, string $key): void
    {
        $typed = (string) $request->validate(['confirm' => ['present', 'nullable', 'string', 'max:100']])['confirm'];
        // không phân biệt hoa thường và dấu: bộ gõ tiếng Việt hay tự thêm dấu
        $plain = fn (string $text): string => Str::upper(Str::ascii(Str::squish($text)));

        if ($plain($typed) !== $plain(__("{$key}.phrase"))) {
            throw ValidationException::withMessages(['confirm' => __("{$key}.confirm_wrong", ['phrase' => __("{$key}.phrase")])]);
        }
    }
}
