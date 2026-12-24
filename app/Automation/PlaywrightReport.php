<?php

namespace App\Automation;

use ZipArchive;

/**
 * Report HTML của Playwright (thư mục playwright-report): index.html nhúng sẵn kết quả dạng .zip base64, ảnh và video nằm ở data/.
 * Đọc được kết quả từ index.html, và gộp cả thư mục thành một file HTML để mở trong khung cách ly như report Allure.
 */
class PlaywrightReport
{
    private const MARK = 'playwrightReportBase64';

    /** Khung cách ly không có localStorage, mà report đọc nó ngay khi mở: cho nó một kho tạm */
    private const SHIM = '<script>try{window.localStorage}catch{Object.defineProperty(window,"localStorage",{value:{}})}</script>';

    private const PREFIX = 'data:application/zip;base64,';

    /** Dữ liệu nhúng sau khi giải nén: chặn file nén độc hại */
    private const MAX_JSON = 100 * 1024 * 1024;

    /** Ảnh, video nhúng vào report một file: nhiều hơn nữa thì hosting 128 MB bộ nhớ không ghép nổi */
    private const MAX_INLINE = 12 * 1024 * 1024;

    public static function is(string $html): bool
    {
        return str_contains($html, self::MARK) && str_contains($html, self::PREFIX);
    }

    /**
     * Nội dung các file JSON nhúng trong report: report.json và mỗi file test một file.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function data(string $html): array
    {
        [$from, $length] = self::embedded($html);
        $temp = (string) tempnam(sys_get_temp_dir(), 'tm-pw');
        $zip = new ZipArchive;
        $found = [];

        try {
            file_put_contents($temp, (string) base64_decode(substr($html, $from, $length)));

            if ($length === 0 || $zip->open($temp, ZipArchive::RDONLY) !== true) {
                return [];
            }

            $size = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);

                if ($entry === false || ! str_ends_with($entry['name'], '.json') || ($size += (int) $entry['size']) > self::MAX_JSON) {
                    continue;
                }

                $json = json_decode((string) $zip->getFromIndex($i), true);
                is_array($json) && $found[$entry['name']] = $json;
            }

            $zip->close();
        } finally {
            @unlink($temp);
        }

        return $found;
    }

    /**
     * Ảnh, video được nhúng thẳng vào report, ảnh trước. File không vừa thì bỏ khỏi report. Trace mở bằng trình xem riêng nên không nhúng.
     *
     * @param  callable(string): (string|false)  $read  nội dung của data/<tên file>
     */
    public static function singleFile(string $html, callable $read): string
    {
        $data = self::data($html);
        $paths = [];

        foreach ($data as $json) {
            self::eachAttachment($json, function (array $a) use (&$paths): array {
                isset($a['path']) && is_string($a['path']) && $paths[$a['path']] = (string) ($a['contentType'] ?? '');

                return $a;
            });
        }

        uasort($paths, fn (string $a, string $b): int => str_starts_with($b, 'image/') <=> str_starts_with($a, 'image/'));
        $left = self::MAX_INLINE;
        $urls = [];

        foreach ($paths as $path => $type) {
            if (preg_match('~^data/[\w.-]+$~', (string) $path) !== 1 || preg_match('~^(image|video|text)/[\w.+-]+$~', $type) !== 1) {
                continue;
            }

            $content = $read((string) $path);

            if (is_string($content) && $content !== '' && strlen($content) <= $left) {
                $left -= strlen($content);
                $urls[$path] = "data:{$type};base64,".base64_encode($content);
            }
        }

        $temp = (string) tempnam(sys_get_temp_dir(), 'tm-pw');

        try {
            $zip = new ZipArchive;
            $zip->open($temp, ZipArchive::OVERWRITE);

            foreach ($data as $name => $json) {
                // các bước trỏ tới tệp theo số thứ tự nên không được bỏ bớt: tên bắt đầu bằng "_" thì report tự ẩn
                $json = self::eachAttachment($json, fn (array $a): array => match (true) {
                    ! isset($a['path']) => $a,
                    isset($urls[$a['path']]) => [...$a, 'path' => $urls[$a['path']]],
                    ($a['contentType'] ?? '') === 'application/zip' => ['name' => '_'.($a['name'] ?? ''), 'contentType' => 'application/zip'],
                    default => ['name' => (string) ($a['name'] ?? ''), 'contentType' => 'text/plain', 'body' => __('automation.report.left_out')],
                });
                $zip->addFromString($name, (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
            }

            $zip->close();
            unset($data, $urls);
            [$from, $length] = self::embedded($html);

            $html = $length === 0 ? $html : substr_replace($html, base64_encode((string) file_get_contents($temp)), $from, $length);

            return str_contains($html, self::SHIM) ? $html : (string) preg_replace_callback('/<head[^>]*>/i', fn (array $m): string => $m[0].self::SHIM, $html, 1);
        } finally {
            @unlink($temp);
        }
    }

    /** Thư mục playwright-report nén .zip → report một file (file tạm, nơi gọi xoá); null nếu không phải */
    public static function fromZip(string $path): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            $index = self::locate($zip);

            if ($index === null) {
                return null;
            }

            $folder = substr((string) $zip->getNameIndex($index), 0, -strlen('index.html'));
            $html = self::singleFile((string) $zip->getFromIndex($index), fn (string $file) => $zip->getFromName($folder.$file, (int) config('uploads.max_kb') * 1024 + 1));
            file_put_contents($temp = (string) tempnam(sys_get_temp_dir(), 'tm-pw'), $html);

            return $temp;
        } finally {
            $zip->close();
        }
    }

    public static function locate(ZipArchive $zip): ?int
    {
        return self::all($zip)[0] ?? null;
    }

    /**
     * Vị trí các index.html của report trong file .zip; trace viewer đi kèm cũng có index.html nhưng không có dữ liệu.
     *
     * @return list<int>
     */
    public static function all(ZipArchive $zip): array
    {
        $found = [];

        for ($i = 0; $i < min($zip->numFiles, 50000); $i++) {
            $entry = $zip->statIndex($i);

            if ($entry !== false && preg_match('~(^|/)index\.html$~', $entry['name']) === 1 && ! str_contains($entry['name'], 'node_modules/')
                && $entry['size'] <= (int) config('uploads.report_max_kb') * 1024 && self::is((string) $zip->getFromIndex($i))) {
                $found[] = $i;
            }
        }

        return $found;
    }

    /** @return array{0: int, 1: int} chỗ bắt đầu và độ dài của phần base64 */
    private static function embedded(string $html): array
    {
        // chỗ cuối cùng: mã của report có thể nhắc tới tiền tố này trước đó
        $at = strrpos($html, self::PREFIX);
        $from = $at === false ? 0 : $at + strlen(self::PREFIX);

        return [$from, $at === false ? 0 : strspn($html, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=', $from)];
    }

    /**
     * Đi qua mọi tệp đính kèm của mọi lần thử.
     *
     * @param  array<string, mixed>  $json
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private static function eachAttachment(array $json, callable $change): array
    {
        $lists = isset($json['files']) && is_array($json['files']) ? $json['files'] : [$json];

        foreach ($lists as &$file) {
            foreach ((array) ($file['tests'] ?? []) as $t => $test) {
                foreach ((array) ($test['results'] ?? []) as $r => $result) {
                    if (is_array($result['attachments'] ?? null)) {
                        $new = array_map(fn ($a) => is_array($a) ? $change($a) : $a, $result['attachments']);
                        $file['tests'][$t]['results'][$r]['attachments'] = $new;
                    }
                }
            }
        }
        unset($file);

        if (isset($json['files'])) {
            return [...$json, 'files' => $lists];
        }

        return $lists[0];
    }
}
