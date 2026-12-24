<?php

namespace App\Integrations\Trackers;

use App\Enums\Priority;
use App\Enums\WorkItemType;
use Carbon\CarbonImmutable;

/** Issue đọc từ Jira, GitLab, GitHub, đã quy về cùng một dạng. description là Markdown; group là nhóm trạng thái todo | doing | done. */
final readonly class RemoteIssue
{
    public function __construct(
        public string $id,
        public string $key,
        public string $url,
        public string $title,
        public string $description,
        public string $status,
        public string $group,
        public WorkItemType $type = WorkItemType::Task,
        public ?Priority $priority = null,
        public ?CarbonImmutable $updatedAt = null,
        /** tên loại bên đó khi không phải Epic, Story, Bug, để khớp với loại dự án tự thêm */
        public ?string $typeName = null,
    ) {}
}
