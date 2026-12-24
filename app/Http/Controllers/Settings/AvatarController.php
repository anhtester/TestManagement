<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Rules\SafeFile;
use App\Support\ImageOpener;
use App\Support\SecureUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Ảnh đại diện (tối đa config('uploads.avatar_max_kb') = 2 MB). Qua App\Rules\SafeFile như mọi file tải lên,
 * thêm: chỉ nhận JPG / PNG / WebP theo nội dung thật,
 * lưu ngoài webroot (disk "local"), phục vụ qua URL ký có hạn (User::avatar).
 * Ảnh luôn được vẽ lại bằng GD thành WebP vuông, nên siêu dữ liệu (EXIF, GPS) và phần thừa trong file gốc bị bỏ.
 */
class AvatarController extends Controller
{
    public const SIZE = 256;

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'avatar' => [
                'bail', 'required', 'file',
                new SafeFile(maxKb: (int) config('uploads.avatar_max_kb')),
                'mimes:jpg,jpeg,png,webp',
                'dimensions:min_width=64,min_height=64,max_width=8000,max_height=8000',
            ],
        ]);

        $source = ImageOpener::open((string) file_get_contents($request->file('avatar')->getRealPath()));

        if ($source === false) {
            throw ValidationException::withMessages(['avatar' => __('validation.image', ['attribute' => __('validation.attributes.avatar')])]);
        }

        // cắt hình vuông ở giữa rồi thu về SIZE x SIZE
        $w = imagesx($source);
        $h = imagesy($source);
        $side = min($w, $h);
        $target = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagewebp($target, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        $user = $request->user();
        $old = $user->avatar_path;
        // tên file ngẫu nhiên: URL đổi khi đổi ảnh, không đoán được ảnh của người khác
        $path = 'avatars/'.$user->id.'-'.Str::random(24).'.webp';
        Storage::disk(config('uploads.disk'))->put($path, $bytes);

        $user->forceFill(['avatar_path' => $path])->save();

        SecureUpload::delete($old);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Avatar updated.')]);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            SecureUpload::delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Avatar removed.')]);

        return back();
    }
}
