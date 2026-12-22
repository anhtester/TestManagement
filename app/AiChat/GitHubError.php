<?php

namespace App\AiChat;

use RuntimeException;

/** Lỗi khi gọi GitHub; reason là đuôi khoá dịch ai_chat.error.* để báo người dùng cách sửa. */
class GitHubError extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 0)
    {
        parent::__construct("GitHub: {$reason} ({$status})");
    }
}
