<?php

namespace App\Automation;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Đọc file kết quả của CI thành danh sách test: JUnit XML, Playwright JSON (--reporter=json), Allure (thư mục allure-results
 * nén .zip hoặc từng file *-result.json). Nhận theo nội dung, không theo tên file.
 *
 * @phpstan-type Test array{tc_key: string|null, title: string, file: string|null, variant: string|null, result: string, retries: int, is_flaky: bool, duration_ms: int, error: string|null, at: int|null}
 */
class ReportFile
{
    /** Tổng dung lượng sau khi giải nén: chặn file nén độc hại */
    private const MAX_UNZIPPED = 100 * 1024 * 1024;

    private const MAX_ENTRIES = 20000;

    public const MAX_TESTS = 20000;

    /** @var list<Test> */
    public array $tests = [];

    public string $format = '';

    /** Lúc bắt đầu, mili giây; null nếu file không ghi */
    public ?int $startedAt = null;

    public int $durationMs = 0;

    /** Bên trong một test, mã TC viết đúng dạng của project: CRM_LOGIN_TC_001 */
    private string $pattern;

    public function __construct(string $path, private string $name, string $projectCode)
    {
        $this->pattern = '/(?<![A-Za-z0-9_])'.preg_quote($projectCode, '/').'_[A-Z][A-Z0-9]*_TC_\d+(?!\d)/';
        $head = (string) file_get_contents($path, length: 4);
        $contents = str_starts_with($head, "PK\x03\x04") ? $this->unzip($path) : [(string) file_get_contents($path)];
        $allure = [];

        foreach ($contents as $content) {
            $content = ltrim(str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content);

            if (str_starts_with($content, '<')) {
                $this->junit($content);
            } elseif (is_array($json = json_decode($content, true))) {
                match (true) {
                    isset($json['suites']) && is_array($json['suites']) => $this->playwright($json),
                    isset($json['uuid'], $json['status']) => $allure[] = $json,
                    default => null, // categories.json, *-container.json… của Allure
                };
            }
        }

        $allure !== [] && $this->allure($allure);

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

    /** @return list<string> */
    private function unzip(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->numFiles > self::MAX_ENTRIES) {
            $this->fail('automation.error.bad_zip');
        }

        try {
            $names = [];
            $size = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);

                if ($entry !== false && preg_match('/\.(xml|json)$/i', $entry['name'])) {
                    $names[] = $i;
                    $size += (int) $entry['size'];
                }
            }

            if ($size > self::MAX_UNZIPPED) {
                $this->fail('automation.error.bad_zip');
            }

            return array_map(fn (int $i): string => (string) $zip->getFromIndex($i), $names);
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
        $this->suite($root, null);
    }

    private function suite(SimpleXMLElement $node, ?int $at): void
    {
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

            $this->add([
                'title' => $name, 'file' => trim((string) ($case['file'] ?? $node['file'] ?? '')) ?: ($class ?: null), 'variant' => null,
                'result' => $problem !== null ? 'fail' : (isset($case->skipped) ? 'skipped' : 'pass'),
                'retries' => $retried + count($case->rerunFailure) + count($case->rerunError), 'is_flaky' => $retried > 0 && $problem === null,
                'duration_ms' => (int) round(1000 * (float) str_replace(',', '', (string) $case['time'])),
                'error' => $problem === null ? null : trim((string) $problem['message']."\n".$problem), 'at' => $at,
            ], [implode(' ', $properties), $name, $class]);
        }

        foreach ($node->testsuite as $child) {
            $this->suite($child, $at);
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
                $notes = array_map(fn ($a) => ($a['type'] ?? '').' '.($a['description'] ?? ''), (array) ($test['annotations'] ?? []));

                $this->add([
                    'title' => implode(' › ', [...$path, (string) ($spec['title'] ?? '')]), 'file' => (string) ($spec['file'] ?? $suite['file'] ?? '') ?: null,
                    'variant' => (string) ($test['projectName'] ?? '') ?: null,
                    'result' => match ($status) {
                        'expected', 'flaky' => 'pass', 'skipped' => 'skipped', default => 'fail'
                    },
                    'retries' => max(0, count($attempts) - 1), 'is_flaky' => $status === 'flaky',
                    'duration_ms' => (int) array_sum(array_column($attempts, 'duration')),
                    'error' => $failed === [] || $status === 'expected' ? null : (string) end($failed)['error']['message'],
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

        foreach ($results as $r) {
            $labels = [];

            foreach ((array) ($r['labels'] ?? []) as $label) {
                $labels[(string) ($label['name'] ?? '')][] = (string) ($label['value'] ?? '');
            }

            $status = (string) $r['status'];
            $this->add([
                'title' => (string) ($r['name'] ?? $r['fullName'] ?? ''), 'file' => (string) ($r['fullName'] ?? '') ?: ($labels['suite'][0] ?? null),
                'variant' => $labels['browser'][0] ?? $labels['host'][0] ?? null,
                'result' => match ($status) {
                    'passed' => 'pass', 'skipped', 'unknown' => 'skipped', default => 'fail'
                },
                'retries' => 0, 'is_flaky' => ($r['statusDetails']['flaky'] ?? false) === true && $status === 'passed',
                'duration_ms' => max(0, (int) ($r['stop'] ?? 0) - (int) ($r['start'] ?? 0)),
                'error' => $status === 'passed' ? null : ((string) ($r['statusDetails']['message'] ?? '') ?: null),
                'at' => isset($r['start']) ? (int) $r['start'] : null,
            ], [implode(' ', $labels['testId'] ?? []), implode(' ', $labels['tag'] ?? []), (string) ($r['name'] ?? ''), (string) ($r['fullName'] ?? '')]);
        }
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
        // mã màu của terminal lẫn trong thông báo lỗi
        $test['error'] = $test['error'] === null ? null : mb_substr(mb_scrub(trim((string) preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $test['error']))), 0, 4000);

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
