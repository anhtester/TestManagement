<?php

namespace App\Models\Concerns;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Thùng rác (người dùng chốt 21-12-2026):
 * - xoá = vào thùng rác (deleted_at, deleted_by); phục hồi được trong TRASH_DAYS ngày bởi người đã xoá,
 *   Project Manager của project, Admin (TrashPolicy);
 * - quá hạn: xoá vĩnh viễn = bỏ hết nội dung, xoá lịch sử phiên bản, CHỈ giữ ID + người xoá + thời điểm
 *   (purged_at) để ID không bao giờ bị cấp lại (hợp đồng repo skills);
 * - Deprecated của repo skills là trạng thái, không liên quan thùng rác.
 *
 * @mixin Model
 */
trait HasTrash
{
    use SoftDeletes;

    public const TRASH_DAYS = 30;

    /** @param  int|null  $tokenId  xoá qua MCP: token nào; người xoá vẫn là người sở hữu token */
    public function moveToTrash(?User $user, ?int $tokenId = null): void
    {
        $this->deleted_by = $user?->id;

        if ($tokenId !== null) {
            $this->setAttribute('deleted_via_token_id', $tokenId);
        }

        $this->saveQuietly();
        $this->delete();
    }

    public function restoreFromTrash(): bool
    {
        if ($this->purged_at !== null) {
            return false;
        }

        $this->deleted_by = null;

        return (bool) $this->restore();
    }

    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }

    /** Ngày sẽ bị xoá vĩnh viễn */
    public function purgeAt(): ?CarbonInterface
    {
        return $this->deleted_at?->copy()->addDays(self::TRASH_DAYS);
    }

    /** Bỏ nội dung, giữ ID. */
    public function purge(): void
    {
        $keep = array_merge(static::PURGE_KEEP, ['id', 'project_id', 'module_id', 'deleted_at', 'deleted_by', 'created_at', 'updated_at']);
        $clear = array_diff(static::VERSIONED_FIELDS, $keep);

        foreach ($clear as $field) {
            $this->setAttribute($field, null);
        }

        $this->purged_at = now();
        $this->saveQuietly();

        // requirement, test case có lịch sử phiên bản: xoá luôn (nội dung cũ nằm trong đó)
        if (method_exists($this, 'versions')) {
            $this->versions()->delete();
        }
    }

    /**
     * Mục đang trong thùng rác (chưa xoá vĩnh viễn).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeInTrash(Builder $query): Builder
    {
        return $query->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNotNull($this->getQualifiedDeletedAtColumn())
            ->whereNull($this->qualifyColumn('purged_at'));
    }

    /**
     * Mục đã nằm trong thùng rác quá TRASH_DAYS ngày.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeDueForPurge(Builder $query): Builder
    {
        return $this->scopeInTrash($query)->where($this->getQualifiedDeletedAtColumn(), '<=', now()->subDays(self::TRASH_DAYS));
    }
}
