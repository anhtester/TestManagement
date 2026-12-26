<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Chữ giao diện đọc ở phía server (kiểm tra đủ bản dịch); React tải thẳng file, xem resources/js/lib/words.ts. lang/{locale}.json gộp lên trên lang/vi.json
 * (thiếu bản English thì hiện tiếng Việt, không hiện khoá - rule song-ngu).
 */
class Translations
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    /** @return array<string, string> */
    public static function for(string $locale): array
    {
        return self::$cache[$locale] ??= array_merge(self::load('vi'), $locale === 'vi' ? [] : self::load($locale));
    }

    /** @return array<string, string> */
    private static function load(string $locale): array
    {
        $path = lang_path($locale.'.json');

        if (! File::exists($path)) {
            return [];
        }

        $data = json_decode(File::get($path), true);

        return is_array($data) ? $data : [];
    }
}
