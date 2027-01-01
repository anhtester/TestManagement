<?php

namespace App\Notify;

use App\Models\SystemSetting;

/**
 * Máy chủ gửi mail Admin nhập ở Quản trị → Kênh thông báo. Có nhập thì đè lên MAIL_* của .env, gỡ đi thì về lại .env.
 * Áp dụng lúc mail.manager được tạo (AppServiceProvider), nên lời mời, đặt lại mật khẩu cũng đi qua đây.
 */
final class MailServer
{
    /** ssl = TLS ngay khi nối (cổng 465); tls = STARTTLS (cổng 587) */
    public const ENCRYPTIONS = ['tls', 'ssl'];

    private const KEYS = ['mail.host', 'mail.port', 'mail.encryption', 'mail.username', 'mail.password', 'mail.from', 'mail.from_name'];

    public static function configured(): bool
    {
        return SystemSetting::get('mail.host') !== null;
    }

    public static function apply(): void
    {
        if (! self::configured()) {
            return;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'scheme' => SystemSetting::get('mail.encryption') === 'ssl' ? 'smtps' : 'smtp',
                'host' => SystemSetting::get('mail.host'),
                'port' => (int) SystemSetting::get('mail.port'),
                'username' => SystemSetting::get('mail.username'),
                'password' => SystemSetting::secret('mail.password'),
                'timeout' => 15,
                // chọn STARTTLS mà máy chủ không có thì dừng, không gửi mật khẩu ở dạng đọc được
                'require_tls' => SystemSetting::get('mail.username') !== null,
                'local_domain' => config('mail.mailers.smtp.local_domain'),
            ],
            'mail.from.address' => SystemSetting::get('mail.from'),
            'mail.from.name' => SystemSetting::get('mail.from_name') ?? config('app.name'),
        ]);
    }

    /** @param  array{host: string, port: int, encryption: string, username: string|null, from: string, from_name: string|null}  $data */
    public static function save(array $data, ?string $password): void
    {
        SystemSetting::put('mail.host', $data['host']);
        SystemSetting::put('mail.port', (string) $data['port']);
        SystemSetting::put('mail.encryption', $data['encryption']);
        SystemSetting::put('mail.username', $data['username']);
        SystemSetting::put('mail.from', $data['from']);
        SystemSetting::put('mail.from_name', $data['from_name']);

        if ($data['username'] === null) {
            SystemSetting::putSecret('mail.password', null);
        } elseif ($password !== null) {
            SystemSetting::putSecret('mail.password', $password);
        }
    }

    public static function remove(): void
    {
        foreach (self::KEYS as $key) {
            SystemSetting::put($key, null);
        }
    }

    /**
     * Giá trị đang lưu cho form; mật khẩu chỉ báo là có hay chưa.
     *
     * @return array{host: string|null, port: int|null, encryption: string, username: string|null, from: string|null, from_name: string|null, has_password: bool}
     */
    public static function form(): array
    {
        $port = SystemSetting::get('mail.port');

        return [
            'host' => SystemSetting::get('mail.host'),
            'port' => $port === null ? null : (int) $port,
            'encryption' => SystemSetting::get('mail.encryption') ?? 'tls',
            'username' => SystemSetting::get('mail.username'),
            'from' => SystemSetting::get('mail.from'),
            'from_name' => SystemSetting::get('mail.from_name'),
            'has_password' => SystemSetting::secret('mail.password') !== null,
        ];
    }
}
