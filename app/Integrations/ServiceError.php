<?php

namespace App\Integrations;

use RuntimeException;

/** Lỗi khi gọi dịch vụ ngoài (GitHub, GitLab, Jira); reason là đuôi khoá dịch để báo người dùng cách sửa, detail là câu chính dịch vụ đó trả về. */
class ServiceError extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 0, string $service = 'Dịch vụ ngoài', public readonly ?string $detail = null)
    {
        parent::__construct("{$service}: {$reason} ({$status})");
    }
}
