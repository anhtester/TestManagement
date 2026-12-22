<?php

namespace App\Notify;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Slack Incoming Webhook: mỗi người tự tạo webhook trỏ tới kênh hoặc tin nhắn riêng của mình. */
class Slack
{
    /** Chỉ nhận webhook của Slack, không gửi dữ liệu tới địa chỉ lạ */
    public const PATTERN = '~^https://hooks\.slack\.com/(services|workflows|triggers)/[A-Za-z0-9/_-]{10,}$~';

    public static function send(string $webhook, string $text): void
    {
        if (preg_match(self::PATTERN, $webhook) !== 1) {
            throw new NotifyError('webhook_invalid');
        }

        try {
            $res = Http::timeout(15)->post($webhook, ['text' => $text, 'unfurl_links' => false, 'unfurl_media' => false]);
        } catch (ConnectionException) {
            throw new NotifyError('connection');
        }

        if (! $res->successful()) {
            throw new NotifyError(in_array($res->status(), [403, 404, 410], true) ? 'webhook_invalid' : 'failed', $res->body());
        }
    }

    /** Chữ đưa vào tin Slack: &, <, > phải thoát, nếu không Slack hiểu thành link hoặc nhắc tên */
    public static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
