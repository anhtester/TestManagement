<?php

namespace App\Automation;

use ZipArchive;

/**
 * Tìm kết quả test và report Allure trong artifact (.zip) của GitHub Actions. Artifact thường gói cả log, ảnh, report nhiều
 * file: chỉ lấy file kết quả thật. Một lượt chạy có nhiều artifact (chia máy) thì gộp lại.
 * Một lượt có thể xuất nhiều định dạng của cùng các test: lấy đúng một loại, theo thứ tự Allure, report HTML của Playwright (artifact
 * mặc định playwright-report), Playwright JSON, JUnit.
 */
class ArtifactReader
{
    private const MAX_ENTRIES = 50000;

    /** Tổng dung lượng kết quả sau khi giải nén: chặn file nén độc hại; bằng mức của ReportFile */
    private const MAX_RESULTS = 100 * 1024 * 1024;

    private const MAX_EVIDENCE = 200 * 1024 * 1024;

    /** Số file HTML mở ra xem có phải report Allure không */
    private const MAX_HTML = 5;

    /** @var array<'allure'|'html'|'playwright'|'junit', array<string, string>> nội dung file, theo tên (Allure) hoặc mã băm: trùng thì chỉ giữ một */
    private array $found = ['allure' => [], 'html' => [], 'playwright' => [], 'junit' => []];

    private int $size = 0;

    /** @var array<string, string> evidence của test hỏng: tên file => file tạm */
    private array $evidence = [];

    private int $evidenceSize = 0;

    /** Report Allure một file HTML, hoặc report Playwright đã ghép lại; null nếu không có */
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
            $before = $this->found['allure'];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);

                if ($entry === false) {
                    continue;
                }

                $name = str_replace('\\', '/', $entry['name']);

                if (str_ends_with($name, '.html')) {
                    $html[] = ['index' => $i, 'size' => (int) $entry['size'], 'allure' => stripos($name, 'allure') !== false];
                } elseif (preg_match('/\.(json|xml)$/i', $name) && ! str_contains($name, '-attachment.') && ! preg_match('~(^|/)(allure-report[^/]*|node_modules)/~i', $name) && ! $this->result($zip, $i, $name, (int) $entry['size'])) {
                    return false;
                }
            }

            $sources = array_map(fn (string $c): array => array_column(ReportFile::evidence((array) json_decode($c, true)), 'source'), array_values(array_diff_key($this->found['allure'], $before)));
            $this->takeEvidence($zip, array_merge(...$sources));
            $this->withReport && $this->report === null && $this->findReport($zip, $html);
            $this->playwright($zip, $path);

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
        $kind = (string) array_key_first(array_filter($this->found));
        $ext = ['junit' => 'xml', 'html' => 'html'][$kind] ?? 'json';

        foreach (array_values($files) as $i => $content) {
            $zip->addFromString($kind === 'html' ? "{$i}/index.html" : "{$i}.{$ext}", $content);
        }

        foreach (in_array($kind, ['allure', 'html'], true) ? $this->evidence : [] as $name => $file) {
            $zip->addFile($file, $name);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }

        $zip->close();

        return $path;
    }

    /** @param  list<string>  $sources  tên file đính vào test hỏng, theo kết quả vừa đọc từ chính file .zip này */
    private function takeEvidence(ZipArchive $zip, array $sources): void
    {
        foreach ($sources as $source) {
            $index = $source === '' || isset($this->evidence[$source]) ? false : $zip->locateName($source, ZipArchive::FL_NODIR);
            $size = $index === false ? 0 : (int) ($zip->statIndex($index)['size'] ?? 0);

            if ($index === false || $size > EvidenceStore::limit($source) || $this->evidenceSize + $size > self::MAX_EVIDENCE) {
                continue;
            }

            $this->evidenceSize += $size;
            file_put_contents($this->evidence[$source] = $this->tempFile(), $zip->getStreamIndex($index) ?: '');
        }
    }

    /** Thư mục playwright-report trong artifact: kết quả, evidence, và report (của thư mục đầu tiên) ghép thành một file */
    private function playwright(ZipArchive $zip, string $path): void
    {
        $isNew = false;

        // một artifact có thể gói report của nhiều bộ test (web, api): lấy hết như khi tải lên bằng tay
        foreach (PlaywrightReport::all($zip) as $index) {
            $html = (string) $zip->getFromIndex($index);
            $key = sha1($html);

            if (isset($this->found['html'][$key])) {
                continue;
            }

            $isNew = true;
            $this->found['html'][$key] = $html;
            $names = [];

            foreach (PlaywrightReport::data($html) as $json) {
                foreach (isset($json['files']) ? [] : (array) ($json['tests'] ?? []) as $test) {
                    foreach (ReportFile::failedAttempts((array) $test) as $attempt) {
                        array_push($names, ...array_column(ReportFile::htmlEvidence($attempt), 'source'));
                    }
                }
            }

            $this->takeEvidence($zip, $names);
        }

        if ($isNew && $this->withReport && $this->report === null && ($file = PlaywrightReport::fromZip($path)) !== null) {
            $this->report = $this->temp[] = $file;
        }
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
