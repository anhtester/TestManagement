<?php

namespace App\Integrations;

/** Địa chỉ máy chủ GitLab, Jira do người dùng nhập: dán cả đường dẫn của một trang bên trong cũng nhận. */
final class BaseUrl
{
    /** Phần đường dẫn của trang bên trong Jira; đứng trước nó là địa chỉ gốc (Jira tự dựng có thể nằm ở /jira) */
    private const JIRA_PAGES = '~/(?:browse|projects|secure|issues|rest|plugins|software|servicedesk|login\.jsp)(?:/.*|\?.*)?$~i';

    /** null nếu không phải địa chỉ dùng được */
    public static function clean(string $input): ?string
    {
        $input = trim($input);

        if (preg_match('~^(?!https?://)[a-z][a-z0-9+.-]*://~i', $input)) {
            return null;
        }

        $input = preg_match('~^https?://~i', $input) ? $input : "https://{$input}";
        $parts = parse_url($input);
        $host = strtolower($parts['host'] ?? '');

        // không nhận tài khoản nằm trong địa chỉ, và địa chỉ nội bộ của máy chủ đám mây (nơi giữ khoá của máy)
        if ($parts === false || $host === '' || isset($parts['user']) || ! preg_match('~^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:.]+\])$~', $host) || self::metadata($host)) {
            return null;
        }

        $path = rtrim((string) preg_replace('~/{2,}~', '/', $parts['path'] ?? ''), '/');

        return strtolower($parts['scheme'] ?? 'https').'://'.$host.(isset($parts['port']) ? ":{$parts['port']}" : '').$path;
    }

    public static function jira(string $input): ?string
    {
        $url = self::clean((string) preg_replace('~[?#].*$~', '', trim($input)));

        if ($url === null) {
            return null;
        }

        // Jira Cloud luôn nằm ở gốc tên miền
        return preg_match('~^(https?://[^/]+\.atlassian\.net)(?:/.*)?$~', $url, $m) ? $m[1] : (string) preg_replace(self::JIRA_PAGES, '', $url);
    }

    private static function metadata(string $host): bool
    {
        $host = trim($host, '[]');

        return str_starts_with($host, '169.254.') || str_starts_with($host, 'fe80:') || str_contains($host, '169.254.') || $host === 'fd00:ec2::254' || $host === 'metadata.google.internal';
    }
}
