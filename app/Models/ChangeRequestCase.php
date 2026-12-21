<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một việc với test case do change request gây ra: xem lại, chuyển Deprecated, hoặc viết mới (tc_key trống).
 *
 * @property int $id
 * @property int $change_request_id
 * @property string|null $tc_key
 * @property string $action
 * @property string|null $requirements
 * @property string|null $reason
 * @property int|null $case_version
 * @property string $status
 * @property string|null $note
 * @property int|null $resolved_by
 * @property CarbonInterface|null $resolved_at
 */
#[Fillable(['change_request_id', 'tc_key', 'action', 'requirements', 'reason', 'case_version', 'status', 'note', 'resolved_by', 'resolved_at'])]
class ChangeRequestCase extends Model
{
    public const ACTIONS = ['review', 'deprecate', 'create'];

    public const STATUSES = ['open', 'done', 'skipped'];

    public $timestamps = false;

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<ChangeRequest, $this> */
    public function change(): BelongsTo
    {
        return $this->belongsTo(ChangeRequest::class, 'change_request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
