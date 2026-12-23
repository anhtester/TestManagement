<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

/** Việc gửi ra ngoài hay chạy nền bị hỏng: ghi vào Nhật ký hoạt động kèm lý do, đã che bí mật. */
final class FailureLog
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public static function record(string $log, string $event, array $properties, ?Model $subject = null, ?User $by = null): void
    {
        // ghi nhật ký hỏng cũng không được che mất lỗi gốc
        rescue(function () use ($log, $event, $properties, $subject, $by): void {
            $entry = activity($log)->event($event)->withProperties($properties);

            if ($by ??= auth()->user()) {
                $entry->causedBy($by);
            }

            if ($subject !== null) {
                $entry->performedOn($subject);
            }

            $entry->log($event);
        });
    }

    /** Lời báo lỗi để đọc: bỏ mật khẩu mail, token bot, địa chỉ webhook */
    public static function reason(Throwable $e): string
    {
        $message = $e->getMessage();
        $secrets = array_filter([
            (string) config('mail.mailers.smtp.password'),
            (string) rescue(fn () => SystemSetting::secret('telegram.token'), report: false),
        ]);

        foreach ($secrets as $secret) {
            $message = str_replace([$secret, base64_encode($secret)], '***', $message);
        }

        $message = (string) preg_replace(['~bot\d+:[A-Za-z0-9_-]+~', '~hooks\.slack\.com/services/[A-Za-z0-9/]+~'], ['bot***', 'hooks.slack.com/services/***'], $message);

        return Str::limit($message, 300);
    }
}
