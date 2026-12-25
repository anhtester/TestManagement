@php
    $prefs = $preferences ?? \App\Support\Preferences::defaults();
    // "system" chưa biết sáng hay tối ở server: tạm in light, script đầu trang sửa lại trước khi vẽ
    $theme = $prefs['theme'] === 'dark' ? 'dark' : 'light';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      data-theme="{{ $theme }}"
      data-density="{{ $prefs['density'] }}"
      data-weight="{{ $prefs['text_weight'] }}"
      @if ($prefs['primary'] !== 'blue') data-primary="{{ $prefs['primary'] }}" @endif
      @if ($prefs['accent'] !== 'blue') data-accent="{{ $prefs['accent'] }}" @endif
      @class(['dark' => $theme === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @include('partials.preferences-boot')

        {{-- Màu nền <html> theo token (tokens.css: --bg) để không loé trắng khi tải ở chế độ tối --}}
        <style>
            html { background-color: #F3F5F8; }
            html[data-theme="dark"] { background-color: #0F131B; }
        </style>

        <meta name="app-name" content="{{ config('app.name', 'TestManagement') }}">
        @if ($logo = $page['props']['logoSquare'] ?? null)
            <link rel="icon" href="{{ $logo }}" type="image/webp">
        @else
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @endif

        @fonts

        {{-- chữ giao diện (resources/js/lib/words.ts): báo trình duyệt tải ngay, không đợi JS chạy tới --}}
        <link rel="preload" as="fetch" type="application/json" crossorigin="anonymous" href="{{ Vite::asset('lang/'.(app()->getLocale() === 'en' ? 'en' : 'vi').'.json') }}">
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'TestManagement') }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
