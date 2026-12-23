@php
    /*
     * Trang lỗi: không dựa vào React hay cơ sở dữ liệu, vì chính các phần đó có thể đang hỏng.
     * Lỗi có thể xảy ra trước khi HandlePreferences chạy nên tự đọc cài đặt; địa chỉ không có trong routes thì chưa có
     * phiên đăng nhập: theo sáng / tối của máy, tiếng mặc định.
     * key: nhóm chữ khác với errors.<mã>; refresh: tự tải lại sau từng ấy giây, khi đó không có nút về trang chính.
     */
    $key ??= "errors.$code";
    $prefs = rescue(fn () => \App\Support\Preferences::resolve(request()), \App\Support\Preferences::defaults(), report: false);
    app()->setLocale($prefs['lang']);
    $theme = $prefs['theme'] === 'dark' ? 'dark' : 'light';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      data-theme="{{ $theme }}"
      @if ($prefs['primary'] !== 'blue') data-primary="{{ $prefs['primary'] }}" @endif
      @if ($prefs['accent'] !== 'blue') data-accent="{{ $prefs['accent'] }}" @endif
      @class(['dark' => $theme === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @isset($refresh)
            <meta http-equiv="refresh" content="{{ $refresh }}">
        @endisset
        <title>{{ __("$key.title") }} · {{ config('app.name', 'TestManagement') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @include('partials.preferences-boot', ['preferences' => $prefs])
        @if (is_file(public_path('build/manifest.json')))
            @fonts
            @vite('resources/css/app.css')
        @endif
    </head>
    <body>
        <main class="grid min-h-svh place-items-center p-4">
            <section class="card grid w-full max-w-lg grid-cols-1 gap-4 text-center">
                <span class="font-mono text-[var(--muted)]">{{ $code }}</span>
                <h1>{{ __("$key.title") }}</h1>
                <p class="text-[var(--muted)] wrap-anywhere">{{ __("$key.help", $params ?? []) }}</p>
                @unless (isset($params) || isset($refresh))
                    <p><a class="btn btn-primary" href="/">{{ __('errors.home') }}</a></p>
                @endunless
            </section>
        </main>
    </body>
</html>
