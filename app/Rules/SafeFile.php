<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * File tải lên an toàn: dung lượng tối đa, không thuộc loại chạy được.
 * Chặn theo cả ba lớp, lớp nào cũng đủ để chặn:
 *   1. đuôi file (mọi đoạn sau dấu chấm: "a.pdf.exe", "a.php.jpg"),
 *   2. loại nội dung đọc từ chính file (finfo), không tin đuôi hay Content-Type trình duyệt gửi,
 *   3. chữ ký mã chạy được: đầu file "MZ" / "#!" / ELF, hoặc "<?php", "<script" trong 4 KB đầu / cuối.
 * Cấu hình: config/uploads.php. Dùng: ['required', 'file', new SafeFile] hoặc new SafeFile(maxKb: 2048).
 */
class SafeFile implements ValidationRule
{
    public function __construct(private ?int $maxKb = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('uploads.invalid')->translate();

            return;
        }

        $maxKb = $this->maxKb ?? (int) config('uploads.max_kb');

        if ($value->getSize() > $maxKb * 1024) {
            $fail('uploads.too_large')->translate(['max' => self::formatMb($maxKb)]);

            return;
        }

        if (self::hasBlockedExtension($value->getClientOriginalName())) {
            $fail('uploads.blocked')->translate();

            return;
        }

        $mime = Str::lower((string) $value->getMimeType()); // finfo trên nội dung file

        if (in_array($mime, config('uploads.blocked_mimes'), true)) {
            $fail('uploads.blocked')->translate();

            return;
        }

        if (self::hasExecutableSignature((string) $value->getRealPath())) {
            $fail('uploads.blocked')->translate();
        }
    }

    /** "a.tar.gz" → tar, gz; "BaoCao.PDF.exe" → pdf, exe. Đoạn đầu (tên) không xét. */
    public static function hasBlockedExtension(string $name): bool
    {
        // Windows bỏ qua dấu chấm / khoảng trắng cuối tên: "setup.exe." chạy như "setup.exe"
        $name = Str::lower(rtrim(ltrim($name), " .\t\n\r\0\x0B"));
        $parts = explode('.', $name);
        array_shift($parts);
        $blocked = config('uploads.blocked_extensions');

        foreach ($parts as $i => $part) {
            // "user.ini" là hai đoạn
            if (in_array($part, $blocked, true) || in_array($part.'.'.($parts[$i + 1] ?? ''), $blocked, true)) {
                return true;
            }
        }

        // tên file bắt đầu bằng dấu chấm: .htaccess, .user.ini
        return str_starts_with($name, '.htaccess') || str_starts_with($name, '.user.ini');
    }

    /** Dò 4 KB đầu và cuối file. */
    public static function hasExecutableSignature(string $path): bool
    {
        $size = @filesize($path);

        if ($size === false) {
            return true;
        }

        if ($size === 0) {
            return false;
        }

        $handle = @fopen($path, 'rb');

        // không đọc được (vd phần mềm diệt virus vừa cách ly file): coi là đáng ngờ
        if ($handle === false) {
            return true;
        }

        $head = (string) fread($handle, 4096);
        $tail = '';

        if ($size > 4096) {
            fseek($handle, -4096, SEEK_END);
            $tail = (string) fread($handle, 4096);
        }

        fclose($handle);
        $chunk = Str::lower($head.$tail);

        // file PE (exe, dll) bắt đầu bằng "MZ"; script Unix bắt đầu bằng "#!"; ELF bắt đầu bằng 0x7F "ELF"
        if (str_starts_with($head, 'MZ') || str_starts_with($head, '#!') || str_starts_with($head, "\x7FELF")) {
            return true;
        }

        foreach (config('uploads.blocked_signatures') as $signature) {
            if (str_contains($chunk, Str::lower($signature))) {
                return true;
            }
        }

        return false;
    }

    public static function formatMb(int $kb): string
    {
        return rtrim(rtrim(number_format($kb / 1024, 1, '.', ''), '0'), '.');
    }
}
