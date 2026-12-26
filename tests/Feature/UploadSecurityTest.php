<?php

namespace Tests\Feature;

use App\Rules\SafeFile;
use App\Support\SecureUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UploadSecurityTest extends TestCase
{
    private function passes(UploadedFile $file, ?int $maxKb = null): bool
    {
        return Validator::make(['f' => $file], ['f' => ['required', 'file', new SafeFile($maxKb)]])->passes();
    }

    public function test_limit_is_one_hundred_megabytes_per_file()
    {
        $this->assertSame(102400, config('uploads.max_kb'));
        $this->assertSame(2048, config('uploads.avatar_max_kb'));

        $this->assertTrue($this->passes(UploadedFile::fake()->create('bao-cao.pdf', 102400, 'application/pdf')));
        $this->assertFalse($this->passes(UploadedFile::fake()->create('bao-cao.pdf', 102401, 'application/pdf')));
        $this->assertFalse($this->passes(UploadedFile::fake()->image('anh.png', 100, 100)->size(2049), 2048));
    }

    /** @return array<string, array{string}> */
    public static function blockedNames(): array
    {
        return [
            'exe' => ['setup.exe'], 'msi' => ['cai-dat.msi'], 'js' => ['script.js'], 'bat' => ['run.bat'],
            'cmd' => ['run.cmd'], 'ps1' => ['x.ps1'], 'vbs' => ['x.vbs'], 'scr' => ['x.scr'], 'dll' => ['x.dll'],
            'jar' => ['x.jar'], 'apk' => ['x.apk'], 'sh' => ['x.sh'], 'php' => ['x.php'], 'phtml' => ['x.phtml'],
            'html' => ['x.html'], 'svg' => ['x.svg'], 'hta' => ['x.hta'], 'lnk' => ['x.lnk'], 'xlsm' => ['macro.xlsm'],
            'double extension' => ['bao-cao.pdf.exe'], 'hidden php' => ['anh.php.jpg'], 'upper case' => ['SETUP.EXE'],
            'trailing dot' => ['setup.exe.'], 'htaccess' => ['.htaccess'], 'user.ini' => ['.user.ini'],
        ];
    }

    #[DataProvider('blockedNames')]
    public function test_blocked_extensions_are_rejected(string $name)
    {
        $this->assertFalse($this->passes(UploadedFile::fake()->createWithContent($name, 'hello')), $name);
    }

    /** @return array<string, array{string, string}> */
    public static function disguisedContent(): array
    {
        return [
            'windows exe renamed to pdf' => ['hop-dong.pdf', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF".str_repeat("\x00", 64).'This program cannot be run in DOS mode'],
            'elf binary renamed to png' => ['anh.png', "\x7FELF\x02\x01\x01".str_repeat("\x00", 64)],
            'shell script renamed to txt' => ['ghi-chu.txt', "#!/bin/bash\nrm -rf /\n"],
            // mẫu vô hại: viết như webshell thật thì Microsoft Defender báo có mã độc mỗi lần chạy test
            'php renamed to csv' => ['data.csv', '<?php echo 1; ?>'],
            'html renamed to txt' => ['note.txt', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'],
            'svg renamed to png' => ['logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'php inside image' => ['anh.jpg', "\xFF\xD8\xFF\xE0".str_repeat('A', 200).'<?php echo 1; ?>'],
        ];
    }

    #[DataProvider('disguisedContent')]
    public function test_executable_content_is_rejected_whatever_the_extension(string $name, string $content)
    {
        $this->assertFalse($this->passes(UploadedFile::fake()->createWithContent($name, $content)), $name);
    }

    public function test_normal_files_are_accepted()
    {
        $this->assertTrue($this->passes(UploadedFile::fake()->image('evidence.png', 640, 480)));
        $this->assertTrue($this->passes(UploadedFile::fake()->image('evidence.jpg', 640, 480)));
        $this->assertTrue($this->passes(UploadedFile::fake()->createWithContent('test-cases.csv', "TC ID,Title\nLOGIN-001,Đăng nhập đúng\n")));
        $this->assertTrue($this->passes(UploadedFile::fake()->createWithContent('test-cases.md', "# LOGIN\n\n| TC ID | Title |\n")));
        $this->assertTrue($this->passes(UploadedFile::fake()->createWithContent('run.log', "2026-12-21 PASS LOGIN-001\n")));
        $this->assertTrue($this->passes(UploadedFile::fake()->create('report.pdf', 50, 'application/pdf')));
    }

    public function test_error_message_is_translated()
    {
        app()->setLocale('vi');
        $v = Validator::make(['f' => UploadedFile::fake()->createWithContent('setup.exe', 'x')], ['f' => [new SafeFile]]);
        $this->assertStringContainsString('Không nhận loại tệp này', $v->errors()->first('f'));

        app()->setLocale('en');
        $v = Validator::make(['f' => UploadedFile::fake()->create('big.pdf', 102401)], ['f' => [new SafeFile]]);
        $this->assertSame('The file is larger than 100 MB.', $v->errors()->first('f'));
    }

    public function test_files_are_stored_privately_with_random_names()
    {
        Storage::fake('local');

        $path = SecureUpload::store(UploadedFile::fake()->image('Ảnh lỗi bước 4.png', 100, 100), 'evidence');

        $this->assertMatchesRegularExpression('#^evidence/[0-9a-f-]{36}\.png$#', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertFileDoesNotExist(public_path($path));
    }

    public function test_security_headers_are_sent()
    {
        $this->get('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
