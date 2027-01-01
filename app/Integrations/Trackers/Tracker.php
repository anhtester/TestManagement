<?php

namespace App\Integrations\Trackers;

use App\Enums\Priority;
use App\Enums\WorkItemType;
use Carbon\CarbonInterface;

/** Nơi quản lý issue bên ngoài. Lỗi ném App\Integrations\ServiceError. */
interface Tracker
{
    public const LIMIT = 300;

    /**
     * Kiểm token, project trước khi lưu kết nối.
     *
     * @return array{target: string, remote_id: string|null, login: string|null, bug_type: string|null}
     */
    public function connect(): array;

    /**
     * Project bên kia: id không đổi và tên đang dùng. Gọi xong thì các lệnh sau dùng tên đó, kể cả khi bên kia vừa đổi tên.
     *
     * @return array{target: string, remote_id: string|null}
     */
    public function project(): array;

    /** Mã hoặc địa chỉ issue người dùng dán vào → mã dùng cho find(); null nếu không đúng dạng; issue của project khác thì ném lỗi other_target */
    public function reference(string $input): ?string;

    public function find(string $id): RemoteIssue;

    /** @return list<RemoteIssue> tối đa LIMIT issue có thay đổi từ lúc $since, đổi trước đứng trước */
    public function changed(CarbonInterface $since): array;

    /** @return list<RemoteIssue> issue khớp điều kiện nhập: $since null là issue đang mở, mới nhất trước; không thì cái vừa đổi, đổi trước đứng trước */
    public function importable(?string $filter, ?CarbonInterface $since, int $limit): array;

    /** Nơi không có mức ưu tiên (GitLab, GitHub) bỏ qua $priority: IssueBody ghi mức đó trong mô tả */
    public function create(string $title, string $markdown, WorkItemType $type, ?Priority $priority = null, ?string $typeName = null): RemoteIssue;

    /** Đưa issue sang nhóm trạng thái todo | doing | done */
    public function move(string $id, string $group): RemoteIssue;

    /** Nhóm trạng thái tương ứng bên kia: GitLab, GitHub chỉ có mở và đóng nên "đang làm" cũng là mở */
    public function group(string $local): string;
}
