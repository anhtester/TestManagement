<?php

namespace App\Ingest;

use App\Enums\Platform;

/**
 * Một file Markdown của repo skills. Requirement còn nằm ở stories/story_*.md và file index, test case còn nằm ở
 * parts/part_*.md. File không có bảng nào hợp thì isEmpty() = true.
 */
class MarkdownDocument extends TableDocument
{
    public function __construct(string $path, string $markdown, ?Platform $platform = null)
    {
        $this->path = $path;
        $title = preg_match('/^#\s+(.+)$/mu', $markdown, $m) ? trim($m[1]) : '';

        if (preg_match('/Module\s+(.+?)\s*\(`([A-Z][A-Z0-9]*)`\)/u', $title, $m)) {
            $this->module = ['name' => $m[1], 'prefix' => $m[2]];
        }

        $this->platform = $platform ?? $this->detectPlatform($title, $markdown);

        foreach (MarkdownTables::read($markdown) as $table) {
            $this->readTable($table);
        }

        $this->finish();
    }

    /** Tiêu đề file, rồi tên file và thư mục, cuối cùng là dòng "Nền tảng" ở bảng thông tin */
    private function detectPlatform(string $title, string $markdown): ?Platform
    {
        if (preg_match('/·\s*(?:Nền tảng\s*)?\*{0,2}(Web|Mobile|API)\b/u', $title, $m)) {
            return self::platform($m[1]);
        }

        // file index ghi mọi nền tảng ở dòng này nên không dùng để đoán
        return $this->platformFromPath() ?? (! str_contains(basename($this->path), '_SUMMARY')
            && preg_match('/^\|\s*\*{0,2}Nền tảng\*{0,2}\s*\|\s*\*{0,2}([^|·]+)/mu', $markdown, $m)
            && preg_match('/^(Web|Mobile|Android|iOS|API)\b/u', trim($m[1]), $m) ? self::platform($m[1]) : null);
    }
}
