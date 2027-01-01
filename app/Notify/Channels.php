<?php

namespace App\Notify;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserChannel;

/**
 * Kênh thông báo ngoài app và lựa chọn của từng người.
 * - Admin bật / tắt từng kênh cho cả hệ thống (system_settings: notify.email, notify.telegram, notify.slack).
 * - Mỗi người bật / tắt từng kênh và chọn loại thông báo đi qua kênh đó (users.channel_prefs).
 * Trong app (cái chuông) vẫn theo users.muted_notifications như cũ.
 */
final class Channels
{
    public const ALL = ['email', 'telegram', 'slack'];

    /** Chưa chọn gì: email chỉ gửi việc giao cho mình và bị nhắc tên, tránh đầy hộp thư; Telegram, Slack gửi đủ */
    public const DEFAULT_EMAIL = ['assigned', 'mentioned', 'run_assigned', 'job_finished', 'note_assigned', 'batch_waiting', 'automation_failed', 'chat_finished', 'token_expiring'];

    /** Loại trong dữ liệu thông báo → loại người dùng chọn (job_done, job_failed cùng là "job xong"; chat_* cùng là "Chat AI xong") */
    public static function kindKey(string $kind): string
    {
        return match ($kind) {
            'job_done', 'job_failed' => 'job_finished',
            'chat_done', 'chat_failed', 'chat_tests_failed', 'chat_no_reply' => 'chat_finished',
            'token_expired' => 'token_expiring',
            default => $kind,
        };
    }

    /** Admin đã bật kênh này chưa (Telegram còn cần token bot) */
    public static function systemOn(string $channel): bool
    {
        if (! SystemSetting::flag("notify.{$channel}")) {
            return false;
        }

        return $channel !== 'telegram' || SystemSetting::secret('telegram.token') !== null;
    }

    /**
     * Lựa chọn của một người, đã điền mặc định.
     *
     * @return array<string, array{on: bool, kinds: list<string>}>
     */
    public static function prefs(User $user): array
    {
        $saved = $user->channel_prefs ?? [];
        $out = [];

        foreach (self::ALL as $channel) {
            $default = $channel === 'email' ? self::DEFAULT_EMAIL : User::NOTIFICATION_KINDS;
            $kinds = $saved[$channel]['kinds'] ?? $default;
            $out[$channel] = [
                'on' => (bool) ($saved[$channel]['on'] ?? true),
                'kinds' => array_values(array_intersect(User::NOTIFICATION_KINDS, $kinds)),
            ];
        }

        return $out;
    }

    /**
     * Các kênh sẽ nhận loại thông báo này: Admin đã bật, người dùng bật và chọn loại đó, đã nối nơi nhận.
     *
     * @return list<string>
     */
    public static function targets(User $user, string $kind): array
    {
        if ($user->disabled_at !== null) {
            return [];
        }

        $key = self::kindKey($kind);
        $prefs = self::prefs($user);
        $linked = null;
        $out = [];

        foreach (self::ALL as $channel) {
            if (! self::systemOn($channel) || ! $prefs[$channel]['on'] || ! in_array($key, $prefs[$channel]['kinds'], true)) {
                continue;
            }

            if ($channel === 'email') {
                if ($user->email_verified_at !== null) {
                    $out[] = $channel;
                }

                continue;
            }

            $linked ??= $user->channels()->get()->filter(fn (UserChannel $c): bool => $c->linked())->pluck('channel')->all();

            if (in_array($channel, $linked, true)) {
                $out[] = $channel;
            }
        }

        return $out;
    }

    public static function linked(User $user, string $channel): ?UserChannel
    {
        $row = $user->channels()->where('channel', $channel)->first();

        return $row?->linked() ? $row : null;
    }
}
