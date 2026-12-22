<?php

namespace App\Support;

/**
 * Sửa file .env: thay đúng biến đã có, thêm biến chưa có vào cuối; dòng khác (chú thích, biến khác) giữ nguyên.
 * Dùng cho trình cài đặt web và lệnh tm:demo-data.
 */
class EnvFile
{
    /**
     * @param  array<string, string|null>  $values
     */
    public static function set(string $path, array $values, ?string $heading = null): void
    {
        $lines = is_file($path) ? (preg_split('/\R/', (string) file_get_contents($path)) ?: []) : [];

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=/', $line, $m) && array_key_exists($m[1], $values)) {
                $lines[$i] = $m[1].'='.self::quote($values[$m[1]]);
                unset($values[$m[1]]);
            }
        }

        while ($lines !== [] && trim((string) end($lines)) === '') {
            array_pop($lines);
        }

        if ($values !== []) {
            array_push($lines, '', ...($heading === null ? [] : ["# {$heading}"]));

            foreach ($values as $key => $value) {
                $lines[] = $key.'='.self::quote($value);
            }
        }

        file_put_contents($path, implode("\n", $lines)."\n", LOCK_EX);
    }

    /** Giá trị có khoảng trắng, dấu # hay dấu nháy thì bọc trong nháy kép, để dotenv đọc đúng (mật khẩu CSDL hay có ký tự lạ) */
    public static function quote(?string $value): string
    {
        $value ??= '';

        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@+|=-]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }
}
