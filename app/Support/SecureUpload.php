<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lưu file tải lên (đã qua App\Rules\SafeFile) theo rule bao-mat:
 * - ngoài webroot: đĩa config('uploads.disk') = storage/app/private;
 * - tên file ngẫu nhiên, đuôi lấy theo nội dung thật (không giữ tên / đuôi người dùng gửi);
 * - đọc lại qua URL ký có hạn (url()), Laravel phục vụ kèm CSP "sandbox" và không cache.
 * Tên gốc nếu cần hiển thị thì lưu riêng trong CSDL, chỉ để hiển thị.
 */
class SecureUpload
{
    public static function store(UploadedFile $file, string $directory): string
    {
        $extension = Str::lower($file->guessExtension() ?: 'bin');
        $path = trim($directory, '/').'/'.Str::uuid()->toString().'.'.$extension;

        Storage::disk(config('uploads.disk'))->putFileAs(dirname($path), $file, basename($path));

        return $path;
    }

    public static function url(string $path, ?\DateTimeInterface $expires = null): string
    {
        return Storage::disk(config('uploads.disk'))
            ->temporaryUrl($path, $expires ?? now()->addMinutes((int) config('uploads.url_ttl_minutes')));
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(config('uploads.disk'))->delete($path);
        }
    }
}
