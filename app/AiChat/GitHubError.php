<?php

namespace App\AiChat;

use App\Integrations\ServiceError;

/** Lỗi khi gọi GitHub; reason là đuôi khoá dịch ai_chat.error.* để báo người dùng cách sửa. */
class GitHubError extends ServiceError
{
    public function __construct(string $reason, int $status = 0)
    {
        parent::__construct($reason, $status, 'GitHub');
    }
}
