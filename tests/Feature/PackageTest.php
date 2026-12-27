<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

/** Gói cho người dùng tự cài trên máy Windows, Mac: php artisan tm:package --desktop */
class PackageTest extends TestCase
{
    /** Đóng gói mất vài giây: làm một lần cho cả lớp */
    private static ?string $out = null;

    private ZipArchive $zip;

    /** @var list<string> */
    private array $names = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$out === null) {
            self::$out = storage_path('framework/testing/package-'.bin2hex(random_bytes(4)));
            $this->artisan('tm:package', ['--desktop' => true, '--out' => self::$out])->assertSuccessful();
        }

        $this->zip = new ZipArchive;
        $this->assertTrue($this->zip->open(File::glob(self::$out.'/testmanagement-windows-mac-*.zip')[0]));

        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $this->names[] = (string) $this->zip->getNameIndex($i);
        }
    }

    protected function tearDown(): void
    {
        $this->zip->close();

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        (new Filesystem)->deleteDirectory((string) self::$out);
        self::$out = null;

        parent::tearDownAfterClass();
    }

    public function test_it_ships_only_what_users_need()
    {
        foreach ($this->names as $name) {
            $this->assertStringStartsWith('TestManagement/', $name);
            $this->assertDoesNotMatchRegularExpression('~^TestManagement/(\.claude|\.github|\.git/|\.runtime|tests|vendor|node_modules|CLAUDE|README|design/mockup)|roadmap|PLAN\.md|BUGS\.md|/\.env$|\.sqlite~', $name);
        }

        // mọi thứ Dockerfile, compose và bộ cài Windows gọi tới
        foreach (['install.bat', 'tools/windows/tm.ps1', 'tools/windows/helper.php', '.env.install', 'package-lock.json', 'composer.lock', 'compose.yaml', 'Dockerfile',
            '.dockerignore', 'docker/entrypoint.sh', 'design/ui-kit/tokens.css', 'storage/framework/views/.gitignore', 'database/migrations/manifest.json', 'DOC-TRUOC.txt'] as $file) {
            $this->assertContains("TestManagement/{$file}", $this->names);
        }
    }

    public function test_the_mac_files_run_on_double_click()
    {
        foreach (['install.command', 'start.command', 'stop.command', 'tools/mac/tm.sh'] as $file) {
            $this->zip->getExternalAttributesName("TestManagement/{$file}", $system, $attributes);

            $this->assertSame(ZipArchive::OPSYS_UNIX, $system);
            $this->assertSame(0100755, $attributes >> 16, $file);
            // xuống dòng kiểu Windows thì Mac báo "bad interpreter"
            $this->assertStringNotContainsString("\r", (string) $this->zip->getFromName("TestManagement/{$file}"), $file);
        }
    }

    public function test_docs_in_the_package_link_only_to_files_in_it()
    {
        foreach (array_filter($this->names, fn (string $n): bool => str_ends_with($n, '.md') && str_starts_with($n, 'TestManagement/docs/')) as $doc) {
            // bỏ khối mã: `[%s](%s)` trong lệnh mẫu không phải link
            $text = (string) preg_replace('~^( *)```.*?^\1```~ms', '', (string) $this->zip->getFromName($doc));
            preg_match_all('~\]\((?!https?:|#|mailto:)([^)#\s]+)~', $text, $links);

            foreach ($links[1] as $link) {
                $path = dirname($doc)."/{$link}";
                while (preg_match('~[^/]+/\.\./~', $path)) {
                    $path = (string) preg_replace('~[^/]+/\.\./~', '', $path, 1);
                }

                $this->assertContains($path, $this->names, "{$doc}: {$link}");
            }
        }
    }
}
