<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
     * Tìm ngay trong CSDL, cho cột dài hoặc bảng nhiều dòng: từ nào đã gõ cũng phải có trong ít nhất một cột.
     * SQLite (chỉ dùng khi chạy test) không bỏ dấu được nên phải gõ đúng dấu, đúng hoa thường ở chữ có dấu.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  literal-string  ...$columns
     */
    public static function inDatabase(Builder $query, string $term, string ...$columns): void
    {
        foreach (self::terms($term) as $word) {
            $query->where(function (Builder $q) use ($word, $columns): void {
                foreach ($columns as $column) {
                    $q->orWhereRaw(self::column($column)." like ? escape '!'", [self::like($word)]);
                }
            });
        }
    }

    /** @return list<string> các từ đem so bằng inDatabase() */
    public static function terms(string $term): array
    {
        return self::foldsInDatabase() ? self::words($term)
            : (preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Cột đem so: collation bỏ dấu và hoa thường (kể cả cột JSON vốn so từng byte), riêng "đ" phải tự đổi thành "d".
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    private static function column(string $column): string
    {
        return self::foldsInDatabase()
            ? "replace(replace(convert({$column} using utf8mb4) collate utf8mb4_unicode_ci, 'đ', 'd'), 'Đ', 'd')"
            : $column;
    }

    private static function foldsInDatabase(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * Mẫu LIKE cho chuỗi người gõ: "%" và "_" là chữ thường. Dùng kèm `escape '!'` (chạy được cả MySQL lẫn SQLite).
     */
    public static function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }
}
