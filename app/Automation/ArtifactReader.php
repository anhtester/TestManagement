<?php

namespace App\Automation;

use ZipArchive;

/**
 * Tìm kết quả test và report Allure trong artifact (.zip) của GitHub Actions. Artifact thường gói cả log, ảnh, report nhiều
 * file: chỉ lấy file kết quả thật. Một lượt chạy có nhiều artifact (chia máy) thì gộp lại.
 * Một lượt có thể xuất nhiều định dạng của cùng các test: lấy đúng một loại, theo thứ tự Allure, Playwright JSON, JUnit.
 */
class ArtifactReader
{
    private const MAX_ENTRIES = 50000;

    /** Tổng dung lượng kết quả sau khi giải nén: chặn file nén độc hại; bằng mức của ReportFile */
    private const MAX_RESULTS = 100 * 1024 * 1024;

    /** Số file HTML mở ra xem có phải report Allure không */
    private const MAX_HTML = 5;

    /** @var array<'allure'|'playwright'|'junit', array<string, string>> nội dung file, theo tên (Allure) hoặc mã băm: trùng thì chỉ giữ một */
    private array $found = ['allure' => [], 'playwright' => [], 'junit' => []];

    private int $size = 0;

    /** Report Allure một file HTML, null nếu không có */
    public ?string $report = null;

    /** @var list<string> file tạm, xoá khi xong */
    private array $temp = [];

    public function __construct(private bool $withReport) {}

    public function __destruct()
    {
        foreach ($this->temp as $file) {
            @unlink($file);
        }
    }

    public function tempFile(): string
    {
        return $this->temp[] = (string) tempnam(sys_get_temp_dir(), 'tm-ci');
    }

    /** @return bool false: file hỏng hoặc quá lớn */
    public function add(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return false;
            }

            $html = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);

                if ($entry === false) {
                    continue;
                }

                $name = str_replace('\\', '/', $entry['name']);

                if (str_ends_with($name, '.html')) {
                    $html[] = ['index' => $i, 'size' => (int) $entry['size'], 'allure' => stripos($name, 'allure') !== false];
                } elseif (preg_match('/\.(json|xml)$/i', $name) && ! preg_match('~(^|/)(allure-report[^/]*|node_modules)/~i', $name) && ! $this->result($zip, $i, $name, (int) $entry['size'])) {
                    return false;
                }
            }

            $this->withReport && $this->report === null && $this->findReport($zip, $html);

            return true;
        } finally {
            $zip->close();
        }
    }

    /** Gói lại đúng các file kết quả thành một .zip cho ReportFile; null nếu artifact không có kết quả test nào */
    public function results(): ?string
    {
        $files = array_values(array_filter($this->found))[0] ?? [];

        if ($files === []) {
            return null;
        }

        $path = $this->tempFile();
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $ext = $files === $this->found['junit'] ? 'xml' : 'json';

        foreach (array_values($files) as $i => $content) {
            $zip->addFromString("{$i}.{$ext}", $content);
        }

        $zip->close();

        return $path;
    }

    private function result(ZipArchive $zip, int $index, string $name, int $size): bool
    {
        if ($size > self::MAX_RESULTS) {
            return false;
        }

        $content = (string) $zip->getFromIndex($index);
        $kind = match (true) {
            str_ends_with($name, '-result.json') => 'allure',
            str_ends_with(strtolower($name), '.xml') => preg_match('/<testsuites?[\s>]/', $content) === 1 ? 'junit' : null,
            default => str_contains($content, '"suites"') && str_contains($content, '"stats"') ? 'playwright' : null,
        };

        if ($kind === null) {
            return true;
        }

        $key = $kind === 'allure' ? basename($name) : sha1($content);

        if (! isset($this->found[$kind][$key])) {
            $this->size += strlen($content);
            $this->found[$kind][$key] = $content;
        }

        return $this->size <= self::MAX_RESULTS;
    }

    /** @param  list<array{index: int, size: int, allure: bool}>  $files */
    private function findReport(ZipArchive $zip, array $files): void
    {
        $max = (int) config('uploads.report_max_kb') * 1024;
        $files = array_filter($files, fn (array $f): bool => $f['size'] > 0 && $f['size'] <= $max);
        // report một file nhúng cả dữ liệu nên là file lớn nhất
        usort($files, fn (array $a, array $b): int => [$b['allure'], $b['size']] <=> [$a['allure'], $a['size']]);

        foreach (array_slice($files, 0, self::MAX_HTML) as $file) {
            $content = (string) $zip->getFromIndex($file['index']);

            // report HTML của Playwright cũng một file, và có thể nhắc tới chữ allure
            if (str_contains($content, 'playwrightReportBase64')) {
                continue;
            }

            $path = $this->tempFile();
            file_put_contents($path, $content);

            if (ReportStore::isReport($path)) {
                $this->report = $path;

                return;
            }
        }
    }
}
