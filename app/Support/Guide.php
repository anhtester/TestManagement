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
    public const FILES = ['api' => 'API.md', 'mcp' => 'MCP.md', 'runner' => 'RUNNER.md'];

    /** Địa chỉ mẫu viết trong tài liệu, thay bằng địa chỉ thật của hệ thống để chép là chạy được */
    private const SAMPLE_URLS = ['https://tm.example.com', '&lt;địa chỉ hệ thống&gt;', '&lt;system address&gt;'];

    public static function path(string $name, string $locale): string
    {
        $file = self::FILES[$name];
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

        $copy = '<button type="button" class="btn btn-outline btn-sm" data-copy>'.e(__('common.copy')).'</button>';

        return [
            'html' => strtr($html, [
                '<table>' => '<div class="table-wrap" tabindex="0"><table class="table">',
                '</table>' => '</table></div>',
                '<pre>' => '<div class="doc__code"><pre>',
                '</pre>' => '</pre>'.$copy.'</div>',
            ]),
            'sections' => $sections,
        ];
    }
}
