<?php

namespace App\Support;

use GdImage;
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

    /**
     * Như store(), nhưng ảnh JPG / PNG / WebP được vẽ lại để bỏ siêu dữ liệu (EXIF, toạ độ GPS) và phần thừa kẹp trong file.
     * Ảnh không mở được hoặc lớn hơn config('uploads.image_max_pixels') thì trả về null.
     */
    public static function storeClean(UploadedFile $file, string $directory): ?string
    {
        $mime = Str::lower((string) $file->getMimeType());

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return self::store($file, $directory);
        }

        $source = (string) $file->getRealPath();
        [$width, $height] = @getimagesize($source) ?: [0, 0];

        if ($width * $height < 1 || $width * $height > (int) config('uploads.image_max_pixels')) {
            return null;
        }

        $image = ImageOpener::open((string) file_get_contents($source), 3);

        if ($image === false) {
            return null;
        }

        $image = self::upright($image, $source, $mime);
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 90),
            'image/png' => imagepng($image),
            default => imagewebp($image, null, 90),
        };
        $bytes = (string) ob_get_clean();
        $path = trim($directory, '/').'/'.Str::uuid()->toString().'.'.['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        Storage::disk(config('uploads.disk'))->put($path, $bytes);

        return $path;
    }

    /** Điện thoại ghi hướng ảnh trong EXIF: xoay thật trước khi bỏ EXIF */
    public static function upright(GdImage $image, string $source, string $mime): GdImage
    {
        $exif = $mime === 'image/jpeg' && function_exists('exif_read_data') ? @exif_read_data($source) : false;
        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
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
