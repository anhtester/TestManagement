<?php

namespace Tests\Unit;

use App\Automation\FailurePoint;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use PHPUnit\Framework\TestCase;

class FailurePointTest extends TestCase
{
    /** @return array<string, mixed>|null */
    private function point(string $error, ?string $trace = null, ?string $ci = null, ?string $commit = null): ?array
    {
        return FailurePoint::of((new AutomationResult)->forceFill(['error' => $error, 'trace' => $trace, 'file' => 'login.spec.ts']), (new AutomationRun)->forceFill(['ci_url' => $ci, 'commit' => $commit]));
    }

    public function test_playwright_message_gives_the_code_around_the_failed_line(): void
    {
        $error = "Error: sai\n\n   at pages/login.ts:4\n\n  2 | const a = 1;\n  3 |\n> 4 |   await expect(p).toBe(1);\n    |                   ^\n  5 | });\n\n    at LoginPage.check (C:\\repo\\src\\pages\\login.ts:4:19)\n    at C:\\repo\\src\\tests\\login.spec.ts:20:5";
        $point = $this->point($error);
        $this->assertSame(['src/pages/login.ts', 4, null], [$point['path'], $point['line'], $point['url']]);
        $this->assertSame([2, 3, 4, 5], array_column($point['code'], 'line'));
        $this->assertSame(['line' => 4, 'text' => '  await expect(p).toBe(1);', 'bad' => true], $point['code'][2]);
        $this->assertStringNotContainsString('| const a', (string) FailurePoint::withoutCode($error));
        $this->assertStringContainsString('at LoginPage.check', (string) FailurePoint::withoutCode($error));
    }

    public function test_place_from_ci_links_to_the_source_at_that_commit(): void
    {
        $trace = "at /home/runner/work/auto/auto/node_modules/playwright/lib/x.js:9:1\n    at /home/runner/work/auto/auto/src/tests/node_modules/a.ts:7:1\n    at async Page.open (/home/runner/work/auto/auto/src/tests/a b/login.spec.ts:296:11)";
        $point = $this->point('Error: sai', $trace, 'https://github.com/me/auto/actions/runs/1', 'abcdef1234');
        $this->assertSame('https://github.com/me/auto/blob/abcdef1234/src/tests/a%20b/login.spec.ts#L296', $point['url']);
        $this->assertSame([], $point['code']);

        $lab = $this->point('Error: sai', 'at /builds/g/sub/auto/tests/x.spec.ts:3:1', 'https://gitlab.com/g/sub/auto/-/pipelines/9', 'abcdef1234');
        $this->assertSame('https://gitlab.com/g/sub/auto/-/blob/abcdef1234/tests/x.spec.ts#L3', $lab['url']);

        // Java: bỏ dòng của JUnit, Selenium
        $this->assertSame(['LoginTest.java', 45], array_slice(array_values($this->point('x', "at org.junit.Assert.fail(Assert.java:89)\nat com.shop.LoginTest.login(LoginTest.java:45)")), 0, 2));
    }

    public function test_frame_is_read_back_and_plain_errors_have_no_point(): void
    {
        $frame = (string) FailurePoint::frame("a\nb\n\tc\nd\ne\nf", 3);
        $this->assertSame([1, 2, 3, 4, 5], array_column(FailurePoint::code($frame), 'line'));
        $this->assertSame("\tc", FailurePoint::code($frame)[2]['text']);
        $this->assertNull(FailurePoint::frame('a', 5));
        $this->assertNull($this->point("Thiếu mật khẩu\n| cột | bảng |\n 1 | không phải mã"));
    }
}
