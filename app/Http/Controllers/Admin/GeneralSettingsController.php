<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Rules\SafeFile;
use App\Settings\GeneralSettings;
use App\Support\ImageOpener;
use App\Support\Preferences;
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

    /** Ngang gấp chừng này lần chiều cao thì coi là logo ngang */
    private const WIDE = 1.5;

    public function index(Request $request): Response
    {
        $this->adminOnly($request);

        return Inertia::render('admin/general', [
            'settings' => GeneralSettings::current(),
            'icon' => GeneralSettings::imageUrl('icon'),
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
            ...array_map(fn (array $rule): array => ['required', ...array_slice($rule, 1)], $rules),
        ]);
        $look = Preferences::sanitize(array_intersect_key($data, $rules));
        unset($look['dashboard']); // bố cục Tổng quan là của từng người, không đặt chung

        $changed = GeneralSettings::save([
            'name' => $data['name'], 'show_name' => $request->boolean('show_name'),
            'managers_invite' => $request->boolean('managers_invite', GeneralSettings::managersInvite()), 'timezone' => $data['timezone'], 'upload_mb' => (int) $data['upload_mb'],
            'look' => [...GeneralSettings::current()['look'], ...$look],
        ]);

        if ($changed !== []) {
            $this->record($request, $changed);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.general.saved')]);

        return back();
    }

    /** $kind: logo hoặc icon (route chặn giá trị khác) */
    public function image(Request $request, string $kind): RedirectResponse
    {
        $this->adminOnly($request);
        $request->validate(['logo' => [
            'bail', 'required', 'file', new SafeFile(maxKb: (int) config('uploads.avatar_max_kb')), 'mimes:jpg,jpeg,png,webp',
            'dimensions:min_width=32,min_height=32,max_width=8000,max_height=8000',
        ]]);
        $source = ImageOpener::open((string) file_get_contents($request->file('logo')->getRealPath()));

        if ($source === false) {
            throw ValidationException::withMessages(['logo' => __('validation.image', ['attribute' => __('validation.attributes.logo')])]);
        }

        // vẽ lại như ảnh đại diện: bỏ siêu dữ liệu và phần thừa trong file gốc, giữ tỉ lệ và nền trong suốt
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::LOGO_HEIGHT / $h, self::LOGO_WIDTH / $w);
        [$tw, $th] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $target = imagecreatetruecolor($tw, $th);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start();
        imagewebp($target, null, 90);
        GeneralSettings::putImage($kind, (string) ob_get_clean(), $w > $h * self::WIDE);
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
            $this->record($request, [$kind => false]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __("admin.general.{$kind}_removed")]);

        return back();
    }

    /** Logo cho cả trang đăng nhập nên không cần đăng nhập; chỉ trả đúng file đang dùng */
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
