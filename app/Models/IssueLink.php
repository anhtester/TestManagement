<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một ticket ứng với một issue bên ngoài. remote_group, local_group là nhóm trạng thái hai bên ở lần đồng bộ gần nhất: so với
 * hiện tại thì biết bên nào vừa đổi. work_item_id null: người dùng đã gỡ, giữ lại để issue đó không tự nhập vào lần nữa.
 *
 * @property int $id
 * @property int $issue_tracker_id
 * @property int|null $work_item_id
 * @property int|null $unlinked_work_item_id ticket vừa bị gỡ khỏi issue này
 * @property string $external_id
 * @property string $external_key
 * @property string $url
 * @property string $origin pushed | imported | linked
 * @property string|null $remote_status
 * @property string $remote_group
 * @property string $local_group
 * @property string|null $error
 * @property CarbonInterface|null $synced_at
 * @property IssueTracker $tracker
 * @property WorkItem|null $workItem
 */
#[Fillable(['issue_tracker_id', 'work_item_id', 'unlinked_work_item_id', 'external_id', 'external_key', 'url', 'origin', 'remote_status', 'remote_group', 'local_group', 'error', 'synced_at'])]
class IssueLink extends Model
{
    protected function casts(): array
    {
        return ['synced_at' => 'datetime'];
    }

    /** @return BelongsTo<IssueTracker, $this> */
    public function tracker(): BelongsTo
    {
        return $this->belongsTo(IssueTracker::class, 'issue_tracker_id');
    }

    /**
     * Ticket ở thùng rác thì coi như không có: không đồng bộ
     *
     * @return BelongsTo<WorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }
}
