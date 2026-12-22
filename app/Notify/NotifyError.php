<?php

namespace App\Notify;

use RuntimeException;

/** Gửi tới Telegram / Slack không được. reason: connection · token_invalid · chat_blocked · webhook_invalid · failed */
class NotifyError extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
