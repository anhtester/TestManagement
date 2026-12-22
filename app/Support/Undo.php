<?php

namespace App\Support;

use App\Models\Project;
use Inertia\Inertia;

/** Thông báo sau khi xoá kèm nút Hoàn tác: bấm là lấy mục vừa xoá ra khỏi thùng rác (TrashController::restore). */
final class Undo
{
    /** Sau một lượt sửa hàng loạt: bấm Hoàn tác là trả cả lô về như trước (ImportController::revert) */
    public static function batch(string $message, Project $project, string $code, string $type = 'success'): void
    {
        Inertia::flash('toast', [
            'type' => $type, 'message' => $message,
            'undo' => ['url' => "/projects/{$project->code}/imports/{$code}/revert", 'label' => __('trash.undo')],
        ]);
    }

    public static function flash(string $message, Project $project, string $type, int $id): void
    {
        Inertia::flash('toast', [
            'type' => 'success', 'message' => $message,
            'undo' => ['url' => "/projects/{$project->code}/trash/{$type}/{$id}/restore", 'label' => __('trash.undo')],
        ]);
    }
}
