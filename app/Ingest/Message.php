<?php

namespace App\Ingest;

/** Câu thông báo của cổng nhập, theo ngôn ngữ người dùng (lang/*.json, khoá ingest.*). */
class Message
{
    /** @param  array<string, string|int>  $replace */
    public static function get(string $key, array $replace = []): string
    {
        $text = __('ingest.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
