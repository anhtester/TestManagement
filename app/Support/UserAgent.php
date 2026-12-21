<?php

namespace App\Support;

/** Đọc thiết bị, hệ điều hành, trình duyệt từ User-Agent để hiện trong Nhật ký hoạt động. Đoán không ra thì để trống. */
class UserAgent
{
    /** Thứ tự quan trọng: Edge, Opera, Cốc Cốc đều tự nhận là Chrome; Chrome tự nhận là Safari */
    private const BROWSERS = [
        'Edge' => '/Edg(?:e|A|iOS)?\/(\d+)/', 'Opera' => '/(?:OPR|Opera)\/(\d+)/', 'Cốc Cốc' => '/coc_coc_browser\/(\d+)/',
        'Samsung Internet' => '/SamsungBrowser\/(\d+)/', 'Firefox' => '/(?:Firefox|FxiOS)\/(\d+)/',
        'Chrome' => '/(?:HeadlessChrome|Chrome|CriOS)\/(\d+)/', 'Safari' => '/Version\/(\d+)[\d.]* (?:Mobile\/\S+ )?Safari/',
    ];

    /** Windows 11 vẫn tự nhận là NT 10.0 nên không tách được */
    private const SYSTEMS = [
        'Windows 10/11' => '/Windows NT 10/', 'Windows' => '/Windows/', 'iPadOS' => '/iPad/', 'iOS' => '/iPhone|iPod/',
        'Android' => '/Android/', 'macOS' => '/Macintosh|Mac OS X/', 'ChromeOS' => '/CrOS/', 'Linux' => '/Linux/',
    ];

    /** @return array{type: 'desktop'|'mobile'|'tablet'|'tool', system: string|null, browser: string|null}|null */
    public static function describe(?string $agent): ?array
    {
        $agent = trim((string) $agent);

        if ($agent === '') {
            return null;
        }

        $browser = null;

        foreach (self::BROWSERS as $name => $pattern) {
            if (preg_match($pattern, $agent, $m)) {
                $browser = "{$name} {$m[1]}";
                break;
            }
        }

        $system = array_find_key(self::SYSTEMS, fn (string $pattern) => preg_match($pattern, $agent) === 1);

        // AI agent, lệnh tm, curl: không phải trình duyệt, hiện tên chương trình
        if ($browser === null) {
            return ['type' => 'tool', 'system' => $system, 'browser' => mb_substr(explode(' ', $agent)[0], 0, 60)];
        }

        return [
            'type' => match (true) {
                preg_match('/iPad|Tablet/', $agent) === 1 || (str_contains($agent, 'Android') && ! str_contains($agent, 'Mobile')) => 'tablet',
                preg_match('/Mobile|iPhone|iPod/', $agent) === 1 => 'mobile',
                default => 'desktop',
            },
            'system' => $system, 'browser' => $browser,
        ];
    }
}
