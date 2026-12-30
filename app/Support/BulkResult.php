<?php

namespace App\Support;

use App\Models\Project;
use Inertia\Inertia;

/** Thông báo sau một lượt sửa hàng loạt (đợt 4): số mục đã đổi, bị chặn kèm lý do đầu tiên, nút Hoàn tác cả lô */
final class BulkResult
{
    /** @param  array{stats: array<string, int>, batch: string|null, message: string|null}  $done */
    public static function flash(Project $project, array $done, bool $trashed): void
    {
        $stats = $done['stats'];
        $message = match (true) {
            $trashed => __('assets.bulk.trashed', ['count' => $stats['deleted'] ?? 0]),
            ($stats['created'] ?? 0) > 0 => __('assets.bulk.duplicated', ['count' => $stats['created']]),
            default => __('assets.bulk.done', ['updated' => $stats['updated'] ?? 0, 'unchanged' => $stats['unchanged'] ?? 0]),
        };
        $message .= $done['message'] === null ? '' : ' '.__('assets.bulk.blocked', ['count' => $stats['blocked'] ?? 0, 'reason' => $done['message']]);
        $type = ($stats['blocked'] ?? 0) > 0 ? 'warning' : 'success';

        ($stats['created'] ?? 0) + ($stats['updated'] ?? 0) + ($stats['deleted'] ?? 0) > 0 && $done['batch'] !== null
            ? Undo::batch($message, $project, $done['batch'], $type)
            : Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }
}
