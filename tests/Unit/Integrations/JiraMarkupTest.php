<?php

namespace Tests\Unit\Integrations;

use App\Integrations\BaseUrl;
use App\Integrations\GitLab;
use App\Integrations\Trackers\JiraMarkup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Đổi mô tả giữa Markdown và wiki markup của Jira; đọc địa chỉ người dùng dán vào */
class JiraMarkupTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function toJira(): array
    {
        return [
            'tiêu đề, đậm, gạch ngang' => ["## Bước\n\n**Bấm** ~~Lưu~~", "h2. Bước\n\n*Bấm* -Lưu-"],
            'nghiêng' => ['mở *trang chủ* ngay', 'mở _trang chủ_ ngay'],
            'danh sách' => ["1. Mở\n2. Bấm\n   - con", "# Mở\n# Bấm\n** con"],
            'mã giữ nguyên' => ["```js\nconst a = {b: '**c**'};\n```", "{code:javascript}\nconst a = {b: '**c**'};\n{code}"],
            'mã trong câu' => ['gọi `x{1}` nhé', 'gọi {{x\{1\}}} nhé'],
            'link' => ['[Trang](https://a.vn/x)', '[Trang|https://a.vn/x]'],
            'bảng' => ["| A | B |\n|---|---|\n| 1 |  |", "||A||B||\n|1| |"],
            'ngoặc nhọn không thành macro' => ['giá trị {color}', 'giá trị \{color\}'],
        ];
    }

    #[DataProvider('toJira')]
    public function test_markdown_becomes_jira_markup(string $markdown, string $jira): void
    {
        $this->assertSame($jira, JiraMarkup::fromMarkdown($markdown));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function toMarkdown(): array
    {
        return [
            'tiêu đề, đậm' => ["h2. Bước\r\n*Bấm* nút", "## Bước\n**Bấm** nút"],
            'danh sách' => ["# Mở\n# Bấm\n* a\n** b\n- c", "1. Mở\n1. Bấm\n- a\n  - b\n- c"],
            'mã' => ["{code:java}\nint a = 1; // *x*\n{code}", "```java\nint a = 1; // *x*\n```"],
            'link và ảnh' => ['[Trang|https://a.vn/x] !loi.png|thumbnail!', '[Trang](https://a.vn/x) `loi.png`'],
            'bảng' => ["||A||B||\n|1|2|", "| A | B |\n|---|---|\n|1|2|"],
            'màu bỏ đi, giữ chữ' => ['{color:red}đỏ{color}', 'đỏ'],
        ];
    }

    #[DataProvider('toMarkdown')]
    public function test_jira_markup_becomes_markdown(string $jira, string $markdown): void
    {
        $this->assertSame($markdown, JiraMarkup::toMarkdown($jira));
    }

    public function test_server_addresses_are_cleaned_and_dangerous_ones_refused(): void
    {
        $this->assertSame('https://congty.atlassian.net', BaseUrl::jira('https://congty.atlassian.net/jira/software/projects/CRM/boards/1?x=1'));
        $this->assertSame('https://jira.congty.vn/jira', BaseUrl::jira('https://jira.congty.vn/jira/browse/CRM-1'));
        $this->assertSame('https://gitlab.congty.vn', BaseUrl::clean('gitlab.congty.vn/'));
        $this->assertSame('http://10.0.0.5:8080/git', BaseUrl::clean('http://10.0.0.5:8080/git/'));

        foreach (['', 'https://a:b@gitlab.vn', 'http://169.254.169.254', 'http://metadata.google.internal', 'ftp://x', 'https://a b.vn'] as $bad) {
            $this->assertNull(BaseUrl::clean($bad), $bad);
        }
    }

    public function test_a_gitlab_project_is_read_from_a_path_or_a_pasted_address(): void
    {
        foreach (['group/sub/app', 'https://gitlab.com/group/sub/app', 'https://gitlab.com/group/sub/app/-/issues/3', 'git@gitlab.com:group/sub/app.git'] as $input) {
            $this->assertSame('group/sub/app', GitLab::path($input), $input);
        }

        $this->assertSame('group/app', GitLab::path('https://x.vn/git/group/app', 'https://x.vn/git'));
        $this->assertNull(GitLab::path('app'));
    }
}
