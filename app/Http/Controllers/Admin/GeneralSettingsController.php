<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Rules\SafeFile;
use App\Settings\GeneralSettings;
use App\Support\ImageOpener;
use App\Support\Preferences;
use App\Support\SecureUpload;
use Closure;
use GdImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Quản trị → Cài đặt chung: trước đây các mục này chỉ sửa được trong .env */
class GeneralSettingsController extends Controller
{
    /** Logo thu về chiều cao này: đủ nét cho màn hình 2x, 3x ở mọi cỡ chữ */
    private const LOGO_HEIGHT = 160;

    private const LOGO_WIDTH = 640;

    /** Ảnh nền đăng nhập: đủ nét khi phủ màn hình 2K, file chỉ vài trăm KB */
    private const BACKGROUND_WIDTH = 2560;

    private const BACKGROUND_HEIGHT = 1600;

    /** Ảnh nền tải ở trang mọi người mở đầu tiên nên phải nhẹ: vượt mức này thì nén thêm một nấc (người dùng yêu cầu 01-01-2027) */
    private const BACKGROUND_BYTES = 400 * 1024;

    private const BACKGROUND_QUALITY = [82, 72, 60];

    /** Ngang gấp chừng này lần chiều cao thì coi là logo ngang */
    private const WIDE = 1.5;

    public function index(Request $request): Response
    {
        $this->adminOnly($request);

        return Inertia::render('admin/general', [
            'settings' => GeneralSettings::current(),
            'icon' => GeneralSettings::imageUrl('icon'),
            'background' => GeneralSettings::imageUrl('background'),
            'samples' => array_map(fn (string $id): array => [
                'id' => $id, ...array_combine(GeneralSettings::LOGIN_LAYOUTS, array_map(fn (string $layout): string => GeneralSettings::sampleUrl($id, $layout), GeneralSettings::LOGIN_LAYOUTS)),
            ], GeneralSettings::LOGIN_SAMPLES),
            'backgroundMaxMb' => intdiv((int) config('uploads.background_max_kb'), 1024),
            'timezones' => GeneralSettings::timezones(),
            'maxUploadMb' => GeneralSettings::MAX_UPLOAD_MB,
            'serverUploadMb' => GeneralSettings::serverUploadMb(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        $rules = array_intersect_key(Preferences::rules(), array_flip(GeneralSettings::LOOK));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'show_name' => ['required', 'boolean'],
            'managers_invite' => ['sometimes', 'boolean'],
            'timezone' => ['required', 'string', Rule::in(GeneralSettings::timezones())],
            'upload_mb' => ['required', 'integer', 'between:1,'.GeneralSettings::MAX_UPLOAD_MB],
            'login_background' => ['sometimes', 'string', Rule::in(GeneralSettings::LOGIN_BACKGROUNDS)],
            'login_image' => ['sometimes', 'string', Rule::in([GeneralSettings::LOGIN_UPLOAD, ...GeneralSettings::LOGIN_SAMPLES]), $this->needsUpload(...)],
            'login_layout' => ['sometimes', 'string', Rule::in(GeneralSettings::LOGIN_LAYOUTS)],
            'login_text' => ['sometimes', 'nullable', 'string', 'max:'.GeneralSettings::LOGIN_TEXT_MAX],
            ...array_map(fn (array $rule): array => ['required', ...array_slice($rule, 1)], $rules),
        ]);
        $look = Preferences::sanitize(array_intersect_key($data, $rules));
        unset($look['dashboard'], $look['columns']); // của từng người, không đặt chung

        $now = GeneralSettings::current();
        $changed = GeneralSettings::save([
            'name' => $data['name'], 'show_name' => $request->boolean('show_name'),
            'managers_invite' => $request->boolean('managers_invite', $now['managers_invite']), 'timezone' => $data['timezone'], 'upload_mb' => (int) $data['upload_mb'],
            'login_background' => $data['login_background'] ?? $now['login_background'],
            'login_image' => $data['login_image'] ?? $now['login_image'],
            'login_layout' => $data['login_layout'] ?? $now['login_layout'],
            'login_text' => array_key_exists('login_text', $data) ? (string) $data['login_text'] : $now['login_text'],
            'look' => [...$now['look'], ...$look],
        ]);

        if ($changed !== []) {
            $this->record($request, $changed);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.general.saved')]);

        return back();
    }

    /** $kind: logo, icon hoặc background (route chặn giá trị khác) */
    public function image(Request $request, string $kind): RedirectResponse
    {
        $this->adminOnly($request);
        $photo = $kind === 'background';
        // ảnh nền có tên trường riêng để báo lỗi đúng cỡ, đúng tên
        $field = $photo ? 'background' : 'logo';
        $request->validate([$field => [
            'bail', 'required', 'file', new SafeFile(maxKb: (int) config($photo ? 'uploads.background_max_kb' : 'uploads.avatar_max_kb')), 'mimes:jpg,jpeg,png,webp',
            $photo ? 'dimensions:min_width=800,min_height=500,max_width=8000,max_height=8000' : 'dimensions:min_width=32,min_height=32,max_width=8000,max_height=8000',
        ]]);
        $file = $request->file($field);
        $source = ImageOpener::open((string) file_get_contents($file->getRealPath()), $photo ? 3 : 2);

        if ($source === false) {
            throw ValidationException::withMessages([$field => __('validation.image', ['attribute' => __("validation.attributes.{$field}")])]);
        }

        if ($photo) {
            $source = SecureUpload::upright($source, (string) $file->getRealPath(), (string) $file->getMimeType());
        }

        // vẽ lại như ảnh đại diện: bỏ siêu dữ liệu và phần thừa trong file gốc, giữ tỉ lệ và nền trong suốt
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = $photo
            ? min(1, max(self::BACKGROUND_WIDTH / $w, self::BACKGROUND_HEIGHT / $h))
            : min(1, self::LOGO_HEIGHT / $h, self::LOGO_WIDTH / $w);
        [$tw, $th] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $target = imagecreatetruecolor($tw, $th);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        GeneralSettings::putImage($kind, $this->webp($target, $photo ? self::BACKGROUND_QUALITY : [90]), $w > $h * self::WIDE);
        imagedestroy($source);
        imagedestroy($target);

        $this->record($request, [$kind => true]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __("admin.general.{$kind}_saved")]);

        return back();
    }

    public function removeImage(Request $request, string $kind): RedirectResponse
    {
        $this->adminOnly($request);

        if (GeneralSettings::imageUrl($kind) !== null) {
            GeneralSettings::removeImage($kind);

            if ($kind === 'background' && GeneralSettings::loginImage() === GeneralSettings::LOGIN_UPLOAD) {
                SystemSetting::put('general.login_image', null);

                if (SystemSetting::get('general.login_background') === 'image') {
                    SystemSetting::put('general.login_background', null);
                }
            }

            $this->record($request, [$kind => false]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __("admin.general.{$kind}_removed")]);

        return back();
    }

    /** @param  non-empty-list<int>  $qualities  thử lần lượt tới khi đủ nhẹ */
    private function webp(GdImage $image, array $qualities): string
    {
        foreach ($qualities as $quality) {
            ob_start();
            imagewebp($image, null, $quality);
            $bytes = (string) ob_get_clean();

            if (strlen($bytes) <= self::BACKGROUND_BYTES) {
                break;
            }
        }

        return $bytes;
    }

    /** Chọn ảnh của mình thì phải tải ảnh lên trước */
    private function needsUpload(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === GeneralSettings::LOGIN_UPLOAD && request()->input('login_background') === 'image' && GeneralSettings::imageUrl('background') === null) {
            $fail('admin.general.login_image_first')->translate();
        }
    }

    /** Logo, ảnh nền cho cả trang đăng nhập nên không cần đăng nhập; chỉ trả đúng file đang dùng */
    public function show(string $file): StreamedResponse
    {
        $path = collect(GeneralSettings::IMAGES)->map(fn (string $kind) => SystemSetting::get("general.{$kind}"))
            ->first(fn (?string $path) => $path !== null && basename($path) === $file);
        $disk = Storage::disk(config('uploads.disk'));
        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->response($path, null, ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** @param  array<string, bool|int|string>  $changed */
    private function record(Request $request, array $changed): void
    {
        activity('general')->causedBy($request->user())->event('general_settings_updated')->withProperties($changed)->log('general_settings_updated');
    }

    private function adminOnly(Request $request): void
    {
        abort_unless((bool) $request->user()?->is_admin, 403);
    }
}
