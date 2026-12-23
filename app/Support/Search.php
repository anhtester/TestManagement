<?php

namespace App\Support;

use Normalizer;

/**
 * Tìm không phân biệt dấu và hoa thường, cùng luật với resources/js/lib/search.ts: mọi từ đã gõ đều phải có mặt,
 * không cần đúng thứ tự. So ở PHP vì collation của CSDL không coi "đ" là "d".
 */
class Search
{
    public static function plain(string $text): string
    {
        $text = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;

        return mb_strtolower(str_replace(['đ', 'Đ'], 'd', (string) preg_replace('/\p{M}+/u', '', $text)));
    }

    /** @return list<string> */
    public static function words(string $query): array
    {
        return preg_split('/\s+/u', self::plain(trim($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @param  list<string>  $words  kết quả của words() */
    public static function matches(array $words, ?string ...$texts): bool
    {
        $haystack = self::plain(implode(' ', array_filter($texts)));

        foreach ($words as $word) {
            if (! str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Mẫu LIKE cho chuỗi người gõ: "%" và "_" là chữ thường. Dùng kèm `escape '!'` (chạy được cả MySQL lẫn SQLite).
     */
    public static function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }
}
