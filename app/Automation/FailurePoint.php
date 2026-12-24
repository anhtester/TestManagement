<?php

namespace App\Automation;

use App\Models\AutomationResult;
use App\Models\AutomationRun;

/**
 * Dòng mã làm test hỏng: đọc từ thông báo lỗi và stack trace đã lưu. Playwright ghi sẵn vài dòng mã quanh chỗ hỏng ("> 296 | …");
 * Allure chỉ ghi file:dòng, nên lúc nhận kết quả hệ thống chèn thêm đoạn mã cùng dạng đó (ReportFile::addCode, tm allure push).
 *
 * @phpstan-type Point array{path: string, line: int, url: string|null, code: list<array{line: int, text: string, bad: bool}>}
 */
class FailurePoint
{
    private const FRAME = '/^[ \t]*(>?)[ \t]*(\d+) \|(.*)$/';

    private const FILE = '\.(?:[cm]?[jt]sx?|java|kt|py|cs|php|rb)):(\d+)~';

    /** Dòng stack "at hàm (đường dẫn:dòng)": đường dẫn được có dấu cách */
    private const STACK = '~^\s*at (?:.*\(|async )?((?:file://)?(?:[A-Za-z]:)?[^():*?"<>|]+'.self::FILE;

    private const PLACE = '~(?:^|[\s(])((?:file://)?(?:[A-Za-z]:[\\\\/])?[^\s():*?"<>|]+'.self::FILE;

    /** Dòng của thư viện, không phải mã của người viết test */
    private const LIBRARY = '~node_modules|node:internal|site-packages|\borg\.(junit|testng|openqa|assertj|hamcrest|apache|gradle)\.|\b(java|jdk|sun|io\.qameta)\.~';

    /** Số dòng hiện trước và sau dòng hỏng; Playwright dùng 2 trước, 2 sau */
    private const AROUND = 2;

    /** @return Point|null */
    public static function of(AutomationResult $result, AutomationRun $run): ?array
    {
        $text = "{$result->error}\n{$result->trace}";
        $code = self::code($text);
        $bad = array_values(array_filter($code, fn (array $c): bool => $c['bad']))[0]['line'] ?? null;
        $places = self::places($text);
        // thông báo có nhiều lỗi: lấy vị trí đi cùng đoạn mã
        $same = array_filter($places, fn (array $p): bool => $p[1] === $bad);
        // dòng "at pages/login.ts:4" của Playwright ghi tắt, stack bên dưới mới đủ đường dẫn
        usort($same, fn (array $a, array $b): int => strlen($b[0]) <=> strlen($a[0]));
        $place = $same[0] ?? $places[0] ?? null;

        if ($place === null) {
            return $bad === null || $result->file === null ? null : ['path' => $result->file, 'line' => $bad, 'url' => null, 'code' => $code];
        }

        $inRepo = self::inRepo($place[0], $run->ci_url);

        return [
            'path' => $inRepo ?? self::short($place[0]), 'line' => $place[1], 'url' => $inRepo === null ? null : self::url($run, $inRepo, $place[1]),
            'code' => $bad === $place[1] ? $code : [],
        ];
    }

    /** Vài dòng mã quanh dòng hỏng, cùng dạng Playwright ghi */
    public static function frame(string $source, int $line): ?string
    {
        $lines = (array) preg_split('/\R/', mb_scrub($source));

        if ($line < 1 || $line > count($lines)) {
            return null;
        }

        $from = max(1, $line - self::AROUND);
        $to = min(count($lines), $line + self::AROUND);
        $rows = [];

        for ($i = $from; $i <= $to; $i++) {
            $rows[] = ($i === $line ? '> ' : '  ').str_pad((string) $i, strlen((string) $to), ' ', STR_PAD_LEFT).' | '.mb_substr((string) $lines[$i - 1], 0, 200);
        }

        return implode("\n", $rows);
    }

    /** Thông báo lỗi không kèm đoạn mã: màn hình đã hiện đoạn mã riêng */
    public static function withoutCode(?string $text): ?string
    {
        if ($text === null || self::code($text) === []) {
            return $text;
        }

        $kept = array_filter((array) preg_split('/\R/', $text), fn ($l): bool => preg_match(self::FRAME, (string) $l) !== 1 && preg_match('/^\s*\|[\s^~]*$/', (string) $l) !== 1);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept))) ?: null;
    }

    /** @return list<array{line: int, text: string, bad: bool}> đoạn mã đầu tiên có đánh dấu dòng hỏng */
    public static function code(string $text): array
    {
        $block = [];

        foreach ([...(array) preg_split('/\R/', $text), ''] as $line) {
            if (preg_match(self::FRAME, (string) $line, $m) === 1) {
                $block[] = ['line' => (int) $m[2], 'text' => (string) preg_replace('/^ /', '', rtrim($m[3])), 'bad' => $m[1] === '>'];
            } elseif (preg_match('/^\s*\|[\s^~]*$/', (string) $line) !== 1) { // dòng chỉ có dấu ^ chỉ cột
                if (in_array(true, array_column($block, 'bad'), true)) {
                    return $block;
                }

                $block = [];
            }
        }

        return [];
    }

    /** @return list<array{0: string, 1: int}> các chỗ trong mã của người viết test, gần chỗ hỏng nhất trước */
    public static function places(string $text): array
    {
        $found = [];

        foreach ((array) preg_split('/\R/', $text) as $line) {
            if (preg_match(self::LIBRARY, (string) $line) !== 1 && (preg_match(self::STACK, (string) $line, $m) === 1 || preg_match(self::PLACE, (string) $line, $m) === 1)) {
                $found[] = [str_replace('\\', '/', (string) preg_replace('~^file://(/(?=[A-Za-z]:))?~', '', $m[1])), (int) $m[2]];
            }
        }

        return $found;
    }

    /** Đường dẫn tính từ gốc repo, khi test chạy trên máy của GitHub Actions, GitLab CI; null nếu không chắc */
    public static function inRepo(string $path, ?string $ciUrl): ?string
    {
        $path = str_replace('\\', '/', $path);
        // GitLab: /builds/<nhóm>/<dự án>/…, biết được nhóm con nhờ địa chỉ pipeline
        $project = preg_match('~^https?://[^/]+/(.+?)/-/~', (string) $ciUrl, $m) === 1 ? preg_quote($m[1], '~') : '[^/]+/[^/]+';

        return preg_match("~^(?:/home/runner/work/[^/]+/[^/]+|/Users/runner/work/[^/]+/[^/]+|[A-Za-z]:/a/[^/]+/[^/]+|/builds/{$project})/(.+)$~", $path, $m) === 1
            && ! str_contains($m[1], '..') ? $m[1] : null;
    }

    private static function url(AutomationRun $run, string $path, int $line): ?string
    {
        $repo = match (true) {
            preg_match('~^(https?://[^/]+/[^/]+/[^/]+)/actions/~', (string) $run->ci_url, $m) === 1 => "{$m[1]}/blob/",
            preg_match('~^(https?://[^/]+/.+?/-)/~', (string) $run->ci_url, $m) === 1 => "{$m[1]}/blob/",
            default => null,
        };

        return $repo === null || preg_match('/^[0-9a-f]{7,64}$/i', (string) $run->commit) !== 1 ? null
            : $repo.$run->commit.'/'.implode('/', array_map(rawurlencode(...), explode('/', $path)))."#L{$line}";
    }

    /** Máy tester chạy: bỏ phần thư mục riêng của máy đó */
    private static function short(string $path): string
    {
        return preg_match('~(?:^|/)((?:src|tests?|e2e|specs?|cypress|playwright|features)/.+)$~i', $path, $m) === 1 ? $m[1] : implode('/', array_slice(explode('/', $path), -3));
    }
}
