<?php

namespace App\Automation;

use App\Support\Memory;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Đọc file kết quả của CI thành danh sách test: report HTML của Playwright (index.html hoặc cả thư mục nén .zip), JUnit XML, Playwright JSON (--reporter=json), Allure (thư mục allure-results
 * nén .zip hoặc từng file *-result.json). Nhận theo nội dung, không theo tên file.
 *
 * @phpstan-type Test array{tc_key: string|null, title: string, file: string|null, variant: string|null, result: string, retries: int, is_flaky: bool, duration_ms: int, error: string|null, at: int|null, params: string|null, dataset: string|null, failure_type: string|null, step: string|null, trace: string|null, evidence: list<array{name: string, source: string, body?: string}>}
 */
class ReportFile
{
    /** Tổng dung lượng sau khi giải nén: chặn file nén độc hại */
    private const MAX_UNZIPPED = 100 * 1024 * 1024;

    private const MAX_ENTRIES = 20000;

    public const MAX_TESTS = 20000;

    /** Phần đầu của stack trace đem lưu; đọc hết thì mở report */
    private const TRACE_LINES = 22;

    /** File mã nguồn đọc từ GitHub, GitLab mỗi lần chạy */
    private const MAX_SOURCES = 10;

    /** Đã đọc kết quả từ report HTML của Playwright: file gửi lên dùng làm report được luôn */
    public bool $isHtmlReport = false;

    /** Giá trị mặc định của các cột chỉ vài định dạng có */
    private const EXTRA = ['params' => null, 'dataset' => null, 'failure_type' => null, 'step' => null, 'trace' => null, 'evidence' => []];

    /** @var list<Test> */
    public array $tests = [];

    public string $format = '';

    /** Thiết bị chung của cả report (nhãn device của Allure); null khi không ghi hoặc mỗi test một máy */
    public ?string $device = null;

    /** Lúc bắt đầu, mili giây; null nếu file không ghi */
    public ?int $startedAt = null;

    public int $durationMs = 0;

    /** File .zip gốc, để EvidenceStore lấy ảnh, video, log của test hỏng; null nếu gửi một file lẻ */
    public ?string $zip = null;

    /** Bên trong một test, mã TC viết đúng dạng của project: CRM_LOGIN_TC_001 */
    private string $pattern;

    /** @var array<int, array{string, int}> test đọc từ JUnit (vị trí trong) => hostname của testsuite, thứ tự file */
    private array $origins = [];

    private int $file = 0;

    public function __construct(public readonly string $path, private string $name, string $projectCode)
    {
        $this->pattern = '/(?<![A-Za-z0-9_])'.preg_quote($projectCode, '/').'_[A-Z][A-Z0-9]*_TC_\d+(?!\d)/';
        Memory::reserve(Memory::REPORT);
        $head = (string) file_get_contents($path, length: 4);
        $contents = str_starts_with($head, "PK\x03\x04") ? $this->unzip($path) : [(string) file_get_contents($path)];
        $allure = $playwright = $junit = [];

        foreach ($contents as $content) {
            $content = ltrim(str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content);

            if (str_starts_with($content, '<') && PlaywrightReport::is($content)) {
                $this->playwrightHtml($content);
            } elseif (str_starts_with($content, '<')) {
                $junit[] = $content;
            } elseif (is_array($json = json_decode($content, true))) {
                match (true) {
                    isset($json['suites']) && is_array($json['suites']) => $playwright[] = $json,
                    isset($json['uuid'], $json['status']) => $allure[] = $json,
                    default => null, // categories.json, *-container.json… của Allure
                };
            }
        }

        // một lượt có thể xuất nhiều định dạng của cùng các test: lấy đúng một loại như ArtifactReader, không thì test bị đếm hai lần
        if ($this->tests === [] && $allure !== []) {
            $this->allure($allure);
        }

        if ($this->tests === []) {
            array_map($this->playwright(...), $playwright);
        }

        if ($this->tests === [] && $junit !== []) {
            $this->format = '';
            array_map($this->junit(...), $junit);
            $this->separateRepeats();
        }

        if ($this->tests === []) {
            $this->fail('automation.error.no_tests');
        }

        if (count($this->tests) > self::MAX_TESTS) {
            $this->fail('automation.error.too_many', ['max' => self::MAX_TESTS]);
        }

        $times = array_filter(array_column($this->tests, 'at'));
        $this->startedAt ??= $times === [] ? null : min($times);

        if ($this->durationMs === 0) {
            $this->durationMs = array_sum(array_column($this->tests, 'duration_ms'));
        }
    }

    /**
     * Repo automation dùng chung cho nhiều dự án: chỉ giữ test mang TC ID của dự án này. Trả về số test đã bỏ.
     */
    public function onlyLinked(): int
    {
        $all = count($this->tests);
        $this->tests = array_values(array_filter($this->tests, fn (array $t): bool => $t['tc_key'] !== null));

        if (count($this->tests) !== $all) {
            $times = array_filter(array_column($this->tests, 'at'));
            $this->startedAt = $times === [] ? $this->startedAt : min($times);
            $this->durationMs = array_sum(array_column($this->tests, 'duration_ms'));
        }

        return $all - count($this->tests);
    }

    /** @return list<string> */
    private function unzip(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->numFiles > self::MAX_ENTRIES) {
            $this->fail('automation.error.bad_zip');
        }

        $this->zip = $path;

        try {
            $names = [];
            $size = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);

                if ($entry !== false && preg_match('/\.(xml|json)$/i', $entry['name']) && ! str_contains($entry['name'], '-attachment.')) {
                    $names[] = $i;
                    $size += (int) $entry['size'];
                }
            }

            if ($size > self::MAX_UNZIPPED) {
                $this->fail('automation.error.bad_zip');
            }

            $contents = array_map(fn (int $i): string => (string) $zip->getFromIndex($i), $names);
            $allure = array_filter($contents, fn (string $c): bool => str_contains($c, '"uuid"') && str_contains($c, '"status"')) !== [];
            $html = $allure ? [] : PlaywrightReport::all($zip);

            // report HTML có cùng các test như file JSON, JUnit của lượt đó mà còn kèm ảnh, video
            return $html === [] ? $contents : array_map(fn (int $i): string => (string) $zip->getFromIndex($i), $html);
        } finally {
            $zip->close();
        }
    }

    private function junit(string $xml): void
    {
        // khai DTD là đường của XXE và "billion laughs"; báo cáo JUnit không bao giờ cần
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            $this->fail('automation.error.unreadable');
        }

        $previous = libxml_use_internal_errors(true);
        $root = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($root === false) {
            $this->fail('automation.error.unreadable');
        }

        if (! in_array($root->getName(), ['testsuites', 'testsuite'], true)) {
            return;
        }

        $this->format = $this->format ?: 'junit';
        $this->file++;
        $this->suite($root, null, '');
    }

    /**
     * JUnit không nói rõ hai testcase y hệt nhau là gì. Khác hostname: Playwright ghi tên project (trình duyệt) ở đó, nên là hai biến thể.
     * Cùng hostname: mỗi bộ dữ liệu một dòng (DataProvider của TestNG), gộp lại thì lần Pass sau che mất lần Fail trước. File khác
     * ghi lại đúng kết quả đó thì vẫn là một (surefire-reports có cả bản của TestNG). Chạy lại thật nằm trong flakyFailure,
     * rerunFailure của chính testcase nên không tới đây. Test chỉ có một lần thì để nguyên: hostname thường là tên máy CI.
     */
    private function separateRepeats(): void
    {
        $same = $copies = [];

        foreach ($this->origins as $i => [$host]) {
            $test = $this->tests[$i];
            $same[implode('|', [$test['file'], $test['title'], $test['tc_key']])][$host][] = $i;
        }

        foreach ($same as $byHost) {
            foreach ($byHost as $host => $rows) {
                $slots = $seen = [];
                $count = 0;

                foreach ($rows as $i) {
                    $test = $this->tests[$i];
                    $file = $this->origins[$i][1];
                    $nth = $seen[$file][$test['result']] = ($seen[$file][$test['result']] ?? -1) + 1;

                    // bản chép của file khác: bỏ hẳn, giữ lại thì bị đếm thành một lần chạy lại
                    if (isset($slots[$test['result']][$nth])) {
                        $copies[$i] = true;

                        continue;
                    }

                    $n = $slots[$test['result']][$nth] = $count++;
                    $test['variant'] = count($byHost) > 1 && $host !== '' ? mb_substr((string) $host, 0, 100) : null;

                    if ($n > 0) {
                        $test['dataset'] = $test['params'] = '#'.($n + 1);
                    }

                    $this->tests[$i] = $test;
                }
            }
        }

        $this->tests = array_values(array_diff_key($this->tests, $copies));
        $this->origins = [];
    }

    private function suite(SimpleXMLElement $node, ?int $at, string $host): void
    {
        $host = trim((string) ($node['hostname'] ?? '')) ?: $host;

        if (isset($node['timestamp']) && ($time = strtotime((string) $node['timestamp'].(preg_match('/(Z|[+-]\d{2}:?\d{2})$/', (string) $node['timestamp']) ? '' : ' UTC'))) !== false) {
            $at = $time * 1000;
        }

        foreach ($node->testcase as $case) {
            $problem = $case->failure[0] ?? $case->error[0] ?? null;
            $retried = count($case->flakyFailure) + count($case->flakyError); // Surefire: fail rồi pass khi chạy lại
            $name = trim((string) $case['name']);
            $class = trim((string) $case['classname']);
            $properties = [];

            foreach ($case->properties->property ?? [] as $property) {
                $properties[] = trim((string) ($property['value'] ?? $property));
            }

            $from = count($this->tests);
            $this->add([
                'title' => $name, 'file' => trim((string) ($case['file'] ?? $node['file'] ?? '')) ?: ($class ?: null), 'variant' => null,
                'result' => $problem !== null ? 'fail' : (isset($case->skipped) ? 'skipped' : 'pass'),
                'retries' => $retried + count($case->rerunFailure) + count($case->rerunError), 'is_flaky' => $retried > 0 && $problem === null,
                'duration_ms' => (int) round(1000 * (float) str_replace(',', '', (string) $case['time'])),
                'error' => $problem === null ? null : trim((string) $problem['message']."\n".$problem), 'at' => $at,
                // JUnit: <failure> là assert sai, <error> là script gãy
                'failure_type' => $problem === null ? null : ($problem->getName() === 'error' ? 'broken' : 'failed'),
            ], [implode(' ', $properties), $name, $class]);

            for ($i = $from; $i < count($this->tests); $i++) {
                $this->origins[$i] = [$host, $this->file];
            }
        }

        foreach ($node->testsuite as $child) {
            $this->suite($child, $at, $host);
        }
    }

    /** @param  array<string, mixed>  $json */
    private function playwright(array $json): void
    {
        $this->format = 'playwright';
        $start = strtotime((string) ($json['stats']['startTime'] ?? ''));
        $this->startedAt = $start === false ? null : min($this->startedAt ?? PHP_INT_MAX, $start * 1000);
        $this->durationMs += (int) ($json['stats']['duration'] ?? 0);

        foreach ($json['suites'] as $suite) {
            $this->playwrightSuite((array) $suite, []);
        }
    }

    private function playwrightHtml(string $html): void
    {
        $this->format = 'playwright';
        $this->isHtmlReport = true;

        foreach (PlaywrightReport::data($html) as $json) {
            if (isset($json['files'])) { // report.json: bản tóm tắt của mọi file
                $this->startedAt = is_numeric($json['startTime'] ?? null) ? min($this->startedAt ?? PHP_INT_MAX, (int) $json['startTime']) : $this->startedAt;
                $this->durationMs += (int) ($json['duration'] ?? 0);

                continue;
            }

            foreach ((array) ($json['tests'] ?? []) as $test) {
                $attempts = array_values(array_filter((array) ($test['results'] ?? []), is_array(...)));
                $outcome = (string) ($test['outcome'] ?? '');
                $failed = self::failedAttempts($test);
                $bad = $failed === [] ? null : end($failed);
                // bản cũ của Playwright ghi lỗi là chuỗi, bản mới là object
                $error = $bad === null ? null : implode("\n\n", array_map(fn ($e): string => (string) (is_array($e) ? $e['message'] ?? '' : $e), (array) ($bad['errors'] ?? [])));
                $path = array_map(strval(...), (array) ($test['path'] ?? []));
                $title = (string) ($test['title'] ?? '');
                $notes = array_map(fn ($a) => ($a['type'] ?? '').' '.($a['description'] ?? ''), (array) ($test['annotations'] ?? []));

                $this->add([
                    'title' => implode(' › ', [...$path, $title]), 'file' => (string) ($test['location']['file'] ?? $json['fileName'] ?? '') ?: null,
                    'variant' => (string) ($test['projectName'] ?? '') ?: null,
                    'result' => match ($outcome) {
                        'expected', 'flaky' => 'pass', 'skipped' => 'skipped', default => 'fail'
                    },
                    'retries' => max(0, count($attempts) - 1), 'is_flaky' => $outcome === 'flaky', 'duration_ms' => (int) array_sum(array_column($attempts, 'duration')),
                    'error' => $error ?: null, 'at' => ($at = strtotime((string) ($attempts[count($attempts) - 1]['startTime'] ?? ''))) === false ? null : $at * 1000,
                    'failure_type' => $bad === null ? null : (in_array($bad['status'] ?? '', ['timedOut', 'interrupted'], true) ? 'broken' : 'failed'),
                    'step' => $bad === null ? null : self::failedStep((array) ($bad['steps'] ?? []), 'title', fn (array $s): bool => isset($s['error'])),
                    'evidence' => array_merge(...array_map(self::htmlEvidence(...), $failed)),
                ], [implode(' ', $notes), $this->allureMessages($attempts), implode(' ', (array) ($test['tags'] ?? [])), $title, implode(' ', $path)]);
            }
        }
    }

    /**
     * Các lần thử hỏng của một test không đạt hoặc chập chờn; test cố ý fail (expected) thì không tính.
     *
     * @param  array<string, mixed>  $test
     * @return list<array<string, mixed>>
     */
    public static function failedAttempts(array $test): array
    {
        return ! in_array($test['outcome'] ?? '', ['unexpected', 'flaky'], true) ? []
            : array_values(array_filter((array) ($test['results'] ?? []), fn ($a): bool => is_array($a) && ! in_array($a['status'] ?? '', ['passed', 'skipped'], true)));
    }

    /**
     * Tệp đính kèm của một lần thử trong report HTML. Không lấy error-context: nó chép cả nội dung ô nhập trên trang.
     *
     * @param  array<string, mixed>  $attempt
     * @return list<array{name: string, source: string, body?: string}>
     */
    public static function htmlEvidence(array $attempt): array
    {
        $files = [];

        foreach ((array) ($attempt['attachments'] ?? []) as $a) {
            $name = is_array($a) ? (string) ($a['name'] ?? '') : '';

            if ($name === '' || $name === 'error-context' || str_starts_with($name, '_') || str_contains((string) ($a['contentType'] ?? ''), 'allure')) {
                continue;
            }

            if (is_string($a['path'] ?? null)) {
                $file = self::evidenceFile($name, basename($a['path']));
                $file !== null && $files[] = $file;
            } elseif (is_string($a['body'] ?? null) && $a['body'] !== '') {
                $files[] = ['name' => self::fileName($name, str_contains((string) ($a['contentType'] ?? ''), 'json') ? 'json' : 'txt'), 'source' => '', 'body' => $a['body']];
            }
        }

        return $files;
    }

    /** @return array{name: string, source: string}|null tên file do script ghi: chỉ nhận tên trần, không đường dẫn */
    private static function evidenceFile(string $name, string $source): ?array
    {
        return preg_match('/^[\w.-]+\.(\w{1,8})$/', $source, $m) === 1 ? ['name' => self::fileName($name, $m[1]), 'source' => $source] : null;
    }

    private static function fileName(string $name, string $extension): string
    {
        $name = trim((string) preg_replace('~[\x00-\x1F/\\\\]+~u', ' ', $name)) ?: 'evidence';

        return str_ends_with(strtolower($name), strtolower(".{$extension}")) ? mb_substr($name, -200) : mb_substr($name, 0, 200).".{$extension}";
    }

    /**
     * @param  array<string, mixed>  $suite
     * @param  list<string>  $path  tên các describe bên ngoài
     */
    private function playwrightSuite(array $suite, array $path): void
    {
        $title = (string) ($suite['title'] ?? '');

        // suite ngoài cùng mang tên file, không phải tên describe
        if ($title !== '' && $title !== ($suite['file'] ?? null)) {
            $path[] = $title;
        }

        foreach ((array) ($suite['specs'] ?? []) as $spec) {
            foreach ((array) ($spec['tests'] ?? []) as $test) {
                $attempts = array_values((array) ($test['results'] ?? []));
                $last = $attempts === [] ? [] : $attempts[count($attempts) - 1];
                $status = (string) ($test['status'] ?? '');
                $failed = array_values(array_filter($attempts, fn ($a) => isset($a['error']['message'])));
                $bad = $failed === [] || $status === 'expected' ? null : end($failed);
                $notes = array_map(fn ($a) => ($a['type'] ?? '').' '.($a['description'] ?? ''), (array) ($test['annotations'] ?? []));

                $this->add([
                    'title' => implode(' › ', [...$path, (string) ($spec['title'] ?? '')]), 'file' => (string) ($spec['file'] ?? $suite['file'] ?? '') ?: null,
                    'variant' => (string) ($test['projectName'] ?? '') ?: null,
                    'result' => match ($status) {
                        'expected', 'flaky' => 'pass', 'skipped' => 'skipped', default => 'fail'
                    },
                    'retries' => max(0, count($attempts) - 1), 'is_flaky' => $status === 'flaky',
                    'duration_ms' => (int) array_sum(array_column($attempts, 'duration')),
                    'error' => $bad === null ? null : (string) $bad['error']['message'],
                    // hết giờ, bị ngắt: script gãy, chưa chắc sản phẩm sai
                    'failure_type' => $bad === null ? null : (in_array($bad['status'] ?? '', ['timedOut', 'interrupted'], true) ? 'broken' : 'failed'),
                    'step' => $bad === null ? null : self::failedStep((array) ($bad['steps'] ?? []), 'title', fn (array $s): bool => isset($s['error'])),
                    'trace' => $bad === null ? null : (string) ($bad['error']['stack'] ?? ''),
                    'at' => ($at = strtotime((string) ($last['startTime'] ?? ''))) === false ? null : $at * 1000,
                ], [implode(' ', $notes), $this->allureMessages($attempts), implode(' ', (array) ($spec['tags'] ?? [])), (string) ($spec['title'] ?? ''), implode(' ', $path)]);
            }
        }

        foreach ((array) ($suite['suites'] ?? []) as $child) {
            $this->playwrightSuite((array) $child, $path);
        }
    }

    /**
     * allure.label('testId', …) trong Playwright được gửi dưới dạng file đính kèm nội bộ của kết quả.
     *
     * @param  list<array<string, mixed>>  $attempts
     */
    private function allureMessages(array $attempts): string
    {
        $text = '';

        foreach ($attempts as $attempt) {
            foreach ((array) ($attempt['attachments'] ?? []) as $file) {
                if (str_contains((string) ($file['contentType'] ?? ''), 'allure.message') && isset($file['body'])) {
                    $message = json_decode((string) base64_decode((string) $file['body'], true), true);

                    foreach ((array) ($message['data']['labels'] ?? []) as $label) {
                        $text .= ($label['name'] ?? '') === 'testId' ? ' '.($label['value'] ?? '') : '';
                    }
                }
            }
        }

        return $text;
    }

    /** @param  list<array<string, mixed>>  $results */
    private function allure(array $results): void
    {
        $this->format = 'allure';
        usort($results, fn ($a, $b) => ($a['start'] ?? 0) <=> ($b['start'] ?? 0)); // chạy lại nằm sau

        $devices = $hosts = [];
        $label = fn (array $r, string $name): ?string => array_column(array_filter((array) ($r['labels'] ?? []), fn ($l) => ($l['name'] ?? '') === $name), 'value')[0] ?? null;
        $same = fn (array $r): string => (string) json_encode([$r['fullName'] ?? null, $r['name'] ?? null, $r['parameters'] ?? []]);

        foreach ($results as $r) {
            $hosts[$same($r)][(string) $label($r, 'host')] = true;
        }

        foreach ($results as $r) {
            $labels = [];

            foreach ((array) ($r['labels'] ?? []) as $label) {
                $labels[(string) ($label['name'] ?? '')][] = (string) ($label['value'] ?? '');
            }

            $devices[] = $labels['device'][0] ?? null;
            $status = (string) $r['status'];
            $bad = in_array($status, ['failed', 'broken'], true);
            [$project, $params, $dataset] = $this->parameters((array) ($r['parameters'] ?? []));
            $this->add([
                'title' => (string) ($r['name'] ?? $r['fullName'] ?? ''), 'file' => (string) ($r['fullName'] ?? '') ?: ($labels['suite'][0] ?? null),
                // tên máy chỉ dùng khi một test có mặt ở nhiều máy trong cùng báo cáo: chạy lại trên CI là một máy mới, không phải biến thể mới
                'variant' => $labels['browser'][0] ?? $labels['device'][0] ?? $project ?? (count($hosts[$same($r)]) > 1 ? ($labels['host'][0] ?? null) : null),
                'result' => match ($status) {
                    'passed' => 'pass', 'skipped', 'unknown' => 'skipped', default => 'fail'
                },
                'retries' => 0, 'is_flaky' => ($r['statusDetails']['flaky'] ?? false) === true && $status === 'passed',
                'duration_ms' => max(0, (int) ($r['stop'] ?? 0) - (int) ($r['start'] ?? 0)),
                'error' => $status === 'passed' ? null : ((string) ($r['statusDetails']['message'] ?? '') ?: null),
                'at' => isset($r['start']) ? (int) $r['start'] : null, 'params' => $params, 'dataset' => $dataset, 'failure_type' => $bad ? $status : null,
                'step' => $bad ? self::failedStep((array) ($r['steps'] ?? []), 'name', fn (array $s): bool => in_array($s['status'] ?? '', ['failed', 'broken'], true)) : null,
                'trace' => $bad ? (string) ($r['statusDetails']['trace'] ?? '') : null, 'evidence' => self::evidence($r),
            ], [implode(' ', $labels['testId'] ?? []), implode(' ', $labels['tag'] ?? []), (string) ($r['name'] ?? ''), (string) ($r['fullName'] ?? '')]);
        }

        $only = array_unique($devices);
        $this->device = count($only) === 1 && ($only[0] ?? '') !== '' ? mb_substr((string) $only[0], 0, 500) : null;
    }

    /**
     * File script đính vào test hỏng, kể cả ở từng bước. Hook (fixture) của Allure nằm ở file khác nên không tính.
     *
     * @param  array<string, mixed>  $result  nội dung một *-result.json
     * @return list<array{name: string, source: string}>
     */
    public static function evidence(array $result): array
    {
        if (! in_array($result['status'] ?? '', ['failed', 'broken'], true)) {
            return [];
        }

        $files = [];
        $walk = function (array $node) use (&$walk, &$files): void {
            foreach ((array) ($node['attachments'] ?? []) as $a) {
                $file = is_array($a) && is_string($a['source'] ?? null) ? self::evidenceFile(is_string($a['name'] ?? null) ? $a['name'] : '', $a['source']) : null;

                if ($file !== null) {
                    $files[$file['source']] = $file;
                }
            }

            foreach ((array) ($node['steps'] ?? []) as $step) {
                is_array($step) && $walk($step);
            }
        };
        $walk($result);

        return array_values($files);
    }

    /**
     * Tham số của test: bộ dữ liệu khác nhau là test khác nhau. Tham số có cờ excluded (Retry, TC ID…) thì Allure cũng không tính
     * vào định danh; "Project" là tên project của Playwright. Giá trị bị che (masked, hidden) chỉ dùng để phân biệt, không hiện.
     *
     * @param  array<mixed, mixed>  $parameters
     * @return array{0: string|null, 1: string|null, 2: string|null} tên project, chữ hiển thị, giá trị để phân biệt
     */
    private function parameters(array $parameters): array
    {
        $project = null;
        $shown = $all = [];

        foreach ($parameters as $p) {
            $name = trim((string) ($p['name'] ?? ''));
            $value = is_scalar($p['value'] ?? null) ? trim((string) $p['value']) : '';

            if ($name === '' || ($p['excluded'] ?? false) === true) {
                continue;
            }

            if ($name === 'Project') {
                $project = $value ?: null;

                continue;
            }

            $all[] = [$name, $value];
            $mode = $p['mode'] ?? 'default';

            if ($mode !== 'hidden') {
                $shown[] = $name.': '.($mode === 'masked' ? '***' : $value);
            }
        }

        sort($all);

        return [$project, $shown === [] ? null : implode(' · ', $shown), $all === [] ? null : (string) json_encode($all, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
    }

    /**
     * Bước hỏng, đi theo nhánh tới bước trong cùng: "Đăng nhập › Bấm nút Login".
     *
     * @param  array<mixed, mixed>  $steps
     * @param  callable(array<string, mixed>): bool  $isBad
     */
    private static function failedStep(array $steps, string $name, callable $isBad): ?string
    {
        foreach ($steps as $step) {
            if ($isBad((array) $step)) {
                return implode(' › ', array_filter([(string) ($step[$name] ?? ''), self::failedStep((array) ($step['steps'] ?? []), $name, $isBad)])) ?: null;
            }
        }

        return null;
    }

    /**
     * Chèn đoạn mã quanh dòng hỏng cho lỗi chỉ có file:dòng (Allure).
     *
     * @param  callable(string): (string|null)  $read  nội dung file theo đường dẫn tính từ gốc repo
     */
    public function addCode(callable $read, ?string $ciUrl): void
    {
        $sources = [];

        foreach ($this->tests as $i => $test) {
            $text = "{$test['error']}\n{$test['trace']}";
            $place = $test['error'] === null || FailurePoint::code($text) !== [] ? null : FailurePoint::places($text)[0] ?? null;
            $path = $place === null ? null : FailurePoint::inRepo($place[0], $ciUrl);

            if ($path === null || (! array_key_exists($path, $sources) && count($sources) >= self::MAX_SOURCES)) {
                continue;
            }

            $sources[$path] ??= (string) $read($path);
            $frame = FailurePoint::frame($sources[$path], $place[1]);

            if ($frame !== null && trim($sources[$path]) !== '') {
                $this->tests[$i]['trace'] = mb_substr("{$frame}\n\n{$test['trace']}", 0, 3000);
            }
        }
    }

    /** Bỏ mã màu của terminal, ký tự hỏng */
    private static function plain(?string $text, int $max): ?string
    {
        $text = $text === null ? '' : trim(mb_scrub((string) preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $text)));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** Stack trace không kèm lại thông báo lỗi đã có ở cột error */
    private static function trace(?string $trace, ?string $error): ?string
    {
        $trace = self::plain($trace, 20000);

        if ($trace === null) {
            return null;
        }

        $trace = $error !== null && str_starts_with($trace, $error) ? ltrim(mb_substr($trace, mb_strlen($error)), "\n\r") : $trace;

        return self::plain(implode("\n", array_slice((array) preg_split('/\R/', $trace), 0, self::TRACE_LINES)), 3000);
    }

    /**
     * Một test có thể phủ nhiều test case: mỗi TC ID một dòng. Nguồn đứng trước được ưu tiên (label testId rồi mới tới tên test).
     *
     * @param  array<string, mixed>  $test
     * @param  list<string>  $sources  các chỗ có thể ghi TC ID
     */
    private function add(array $test, array $sources): void
    {
        $keys = [];

        foreach ($sources as $source) {
            if (preg_match_all($this->pattern, $source, $m)) {
                $keys = array_values(array_unique($m[0]));

                break;
            }
        }

        $test['title'] = mb_substr($test['title'] !== '' ? $test['title'] : $this->name, 0, 500);
        $test['file'] = $test['file'] === null ? null : mb_substr($test['file'], 0, 500);
        $test['variant'] = $test['variant'] === null ? null : mb_substr($test['variant'], 0, 100);
        $test = [...self::EXTRA, ...$test];
        $test['error'] = self::plain($test['error'], 4000);
        $test['trace'] = self::trace($test['trace'], $test['error']);
        $test['step'] = self::plain($test['step'], 500);
        $test['params'] = self::plain($test['params'], 500);

        foreach ($keys ?: [null] as $key) {
            /** @var Test $row */
            $row = ['tc_key' => $key === null ? null : mb_substr($key, 0, 60), ...$test];
            $this->tests[] = $row;
        }
    }

    /** @param  array<string, string|int>  $with */
    private function fail(string $key, array $with = []): never
    {
        throw ValidationException::withMessages(['file' => __($key, ['name' => $this->name, ...$with])]);
    }
}
