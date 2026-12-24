<?php

namespace App\Support;

use GdImage;

/**
 * Mở ảnh bằng GD mà không làm chết yêu cầu vì hết bộ nhớ: ảnh giải nén tốn khoảng 5 byte một điểm ảnh,
 * nhiều hosting chỉ cho 128 MB. Thiếu thì xin thêm cho riêng yêu cầu này, không xin được thì trả false.
 */
class ImageOpener
{
    private const BYTES_PER_PIXEL = 5;

    /** Phần để dành cho việc khác của yêu cầu */
    private const SPARE = 24 * 1024 * 1024;

    /** @param  int  $copies  số bản ảnh cùng cỡ nằm trong bộ nhớ cùng lúc (ảnh gốc, bản xoay, bộ đệm khi nén) */
    public static function open(string $bytes, int $copies = 2): GdImage|false
    {
        [$width, $height] = @getimagesizefromstring($bytes) ?: [0, 0];

        if ($width < 1 || $height < 1 || ! self::reserve($width * $height * self::BYTES_PER_PIXEL * $copies)) {
            return false;
        }

        return @imagecreatefromstring($bytes);
    }

    private static function reserve(int $bytes): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $need = memory_get_usage(true) + $bytes + self::SPARE;

        return $limit < 0 || $limit >= $need || @ini_set('memory_limit', (string) $need) !== false;
    }
}
