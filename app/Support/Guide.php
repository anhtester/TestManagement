<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Hướng dẫn cho người dùng, xem ngay trong app. Nội dung lấy thẳng từ docs/*.md (bản English ở docs/en/), không chép lại chỗ khác.
 * Chỉ các file khai ở FILES mới xem được: phần còn lại của docs/ là tài liệu nội bộ của dự án.
 */
class Guide
{
    /** tên trên địa chỉ => file */
    public const FILES = ['api' => 'API.md', 'cli' => 'CLI.md', 'mcp' => 'MCP.md', 'runner' => 'RUNNER.md', 'chat' => 'AI-CHAT.md'];

    /** Tải về ở /guides/openapi.json, không hiện thành trang */
    public const OPENAPI = 'openapi.json';

    /** Tên hiện ở đầu khung mã; ngôn ngữ khác thì viết hoa (JSON, TOML). Giống languageLabel() trong resources/js/lib/highlight.ts */
    private const LABELS = ['' => '', 'bash' => 'Bash', 'ini' => '.env'];

    /** Số chữ của ô dài nhất để coi là cột ngắn */
    private const SHORT_COLUMN = 24;

    /** Địa chỉ mẫu viết trong tài liệu, thay bằng địa chỉ thật của hệ thống để chép là chạy được */
    private const SAMPLE_URLS = ['https://tm.example.com', '&lt;địa chỉ hệ thống&gt;', '&lt;system address&gt;'];

    public static function path(string $name, string $locale): string
    {
        return self::file(self::FILES[$name], $locale);
    }

    /** Bản OpenAPI của REST API, địa chỉ mẫu đã thay bằng địa chỉ thật */
    public static function openApi(string $locale): string
    {
        return str_replace(self::SAMPLE_URLS[0], rtrim(url('/'), '/'), (string) file_get_contents(self::file(self::OPENAPI, $locale)));
    }

    private static function file(string $file, string $locale): string
    {
        $translated = base_path("docs/{$locale}/{$file}");

        return $locale !== 'vi' && is_file($translated) ? $translated : base_path("docs/{$file}");
    }

    /**
     * @return array{html: string, sections: list<array{id: string, title: string}>}
     */
    public static function render(string $name, string $locale): array
    {
        // HTML trong Markdown (ghi chú cho người sửa) bị bỏ; link lạ kiểu javascript: không qua được
        $html = Str::markdown((string) file_get_contents(self::path($name, $locale)), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $html = str_replace(self::SAMPLE_URLS, e(rtrim(url('/'), '/')), $html);

        // tên trang đã nằm ở đầu trang
        $html = (string) preg_replace('~<h1>.*?</h1>\s*~s', '', $html, 1);

        $sections = [];
        $html = (string) preg_replace_callback('~<h2>(.*?)</h2>~s', function (array $m) use (&$sections): string {
            $title = html_entity_decode(strip_tags($m[1]), ENT_QUOTES);
            $sections[] = ['id' => Str::slug($title), 'title' => $title];

            return '<h2 id="'.Str::slug($title).'">'.$m[1].'</h2>';
        }, $html);

        foreach (self::FILES as $page => $file) {
            $html = str_replace('href="'.$file.'"', 'href="/guides/'.$page.'"', $html);
        }

        // link ra ngoài (trang tải Node, Docker…) mở tab mới, có icon như components/external-link.tsx
        $html = (string) preg_replace(
            '~<a href="(https?://[^"]+)">(.*?)</a>~s',
            '<a href="$1" target="_blank" rel="noreferrer noopener" class="external-link">$2<svg class="external-link__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg></a>',
            $html,
        );

        // trang gọi thử không có file Markdown: trong tài liệu ghi link kiểu #reference
        $html = str_replace('href="#reference"', 'href="/guides/reference"', $html);

        // download: trình duyệt tải file, trang Hướng dẫn không chuyển màn (guide.tsx)
        $html = str_replace('href="'.self::OPENAPI.'"', 'href="/guides/'.self::OPENAPI.'" download', $html);

        $copy = '<button type="button" class="codebox__copy" data-copy><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg><span>'.e(__('common.copy')).'</span></button>';
        $html = (string) preg_replace_callback(
            '~<pre><code(?: class="language-([\w-]+)")?>~',
            fn (array $m): string => '<div class="codebox"><div class="codebox__bar"><span>'.e(self::LABELS[$m[1] ?? ''] ?? Str::upper($m[1] ?? '')).'</span>'.$copy.'</div>'.$m[0],
            $html,
        );

        return [
            'html' => strtr(self::fitColumns($html), [
                '<table>' => '<div class="table-wrap" tabindex="0"><table class="table">',
                '</table>' => '</table></div>',
                '</pre>' => '</pre></div>',
            ]),
            'sections' => $sections,
        ];
    }

    /** Cột toàn chữ ngắn thì ôm sát chữ, cột chữ dài giữ chỗ đủ đọc; cùng ngưỡng với resources/js/lib/markdown-table.ts */
    private static function fitColumns(string $html): string
    {
        return (string) preg_replace_callback('~<table>.*?</table>~s', function (array $table): string {
            preg_match_all('~<tr>(.*?)</tr>~s', $table[0], $rows);
            $longest = [];

            foreach ($rows[1] as $row) {
                preg_match_all('~<t[hd][^>]*>(.*?)</t[hd]>~s', $row, $cells);

                foreach ($cells[1] as $i => $cell) {
                    $longest[$i] = max($longest[$i] ?? 0, mb_strlen(html_entity_decode(strip_tags($cell), ENT_QUOTES)));
                }
            }

            // cột nào cũng ngắn thì để trình duyệt tự chia
            if ($longest === [] || max($longest) <= self::SHORT_COLUMN) {
                return $table[0];
            }

            return (string) preg_replace_callback('~<tr>.*?</tr>~s', function (array $row) use ($longest): string {
                $i = 0;

                return (string) preg_replace_callback('~<(t[hd])\b~', function (array $cell) use ($longest, &$i): string {
                    return '<'.$cell[1].' class="'.($longest[$i++] <= self::SHORT_COLUMN ? 'col-short' : 'col-long').'"';
                }, $row[0]);
            }, $table[0]);
        }, $html);
    }
}
