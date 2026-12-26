<?php

namespace Tests\Feature;

use App\Console\Commands\Package;
use App\Models\User;
use App\Support\Guide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_short_table_columns_fit_their_text()
    {
        foreach (['vi', 'en'] as $locale) {
            $html = Guide::render('chat', $locale)['html'];

            // bảng "Cách chạy": số bước và nơi chạy ngắn, cột việc dài
            $this->assertStringContainsString('<td class="col-short">1</td>', $html);
            $this->assertMatchesRegularExpression('~<td class="col-short">1</td>\s*<td class="col-short">[^<]+</td>\s*<td class="col-long">~', $html);
        }
    }

    public function test_signed_in_users_read_the_guides()
    {
        $this->get('/guides/api')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());

        foreach (array_keys(Guide::FILES) as $name) {
            $this->get("/guides/{$name}")->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('guide')->where('guide', $name)->has('html')->has('sections.0.id'));
        }

        $this->get('/guides/reference')->assertOk()->assertInertia(fn (Assert $page) => $page->component('guide-reference'));

        // tài liệu nội bộ của dự án không xem được ở đây
        $this->get('/guides/plan')->assertNotFound();
    }

    public function test_html_is_ready_to_use_in_the_app()
    {
        foreach (array_keys(Guide::FILES) as $name) {
            foreach (['vi', 'en'] as $locale) {
                ['html' => $html, 'sections' => $sections] = Guide::render($name, $locale);

                $this->assertStringNotContainsString('tm.example.com', $html);   // thay bằng địa chỉ thật
                $this->assertStringNotContainsString('.md"', $html);             // link sang file trong repo sẽ hỏng
                $this->assertStringNotContainsString('PLAN.md', $html);
                $this->assertStringNotContainsString('<!--', $html);
                $this->assertSame(count($sections), count(array_unique(array_column($sections, 'id'))));
            }
        }

        // cần cài thêm gì thì có link tải, mở tab mới
        foreach (['cli' => 'https://nodejs.org/', 'runner' => 'https://code.claude.com/', 'mcp' => 'https://code.claude.com/'] as $name => $link) {
            $this->assertMatchesRegularExpression('~<a href="'.preg_quote($link, '~').'[^"]*" target="_blank"~', Guide::render($name, 'en')['html']);
        }

        $this->assertStringContainsString('href="/guides/runner"', Guide::render('api', 'vi')['html']);
        $this->assertStringContainsString('href="/guides/reference"', Guide::render('api', 'vi')['html']);
        $this->assertStringContainsString('href="/guides/reference"', Guide::render('api', 'en')['html']);
        $this->assertStringContainsString(url('/').'/api/v1', Guide::render('api', 'en')['html']);
    }

    /** Thiếu file trong gói cPanel thì trang hướng dẫn đó hỏng trên hosting */
    public function test_the_hosting_package_ships_every_guide()
    {
        foreach (Guide::FILES as $file) {
            $this->assertContains("docs/{$file}", Package::INCLUDE);
        }
    }

    /** Thư mục mà mã đọc lúc chạy (resource_path) phải có trong gói, thiếu thì trang đó lỗi 500 trên hosting */
    public function test_the_hosting_package_ships_every_resource_read_at_runtime()
    {
        $found = [];

        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all('~resource_path\(["\']([a-z-]+)/~', $file->getContents(), $m);
            $found = [...$found, ...($file->getFilename() === 'Package.php' ? [] : $m[1])];
        }

        $this->assertContains('trace-viewer', $found);

        foreach (array_unique($found) as $dir) {
            $this->assertContains("resources/{$dir}/", Package::INCLUDE);
        }
    }

    /** Sửa bản tiếng Việt mà quên bản tiếng Anh thì số mục, bảng, dòng, khối mã sẽ lệch */
    public function test_english_guides_have_the_same_structure()
    {
        foreach (array_keys(Guide::FILES) as $name) {
            $this->assertNotSame(Guide::path($name, 'vi'), Guide::path($name, 'en'));
            [$vi, $en] = [Guide::render($name, 'vi')['html'], Guide::render($name, 'en')['html']];

            foreach (['<h2', '<table', '<tr', '<li', '<pre'] as $tag) {
                $this->assertSame(substr_count($vi, $tag), substr_count($en, $tag), "{$name}: số {$tag} khác nhau");
            }
        }
    }
}
