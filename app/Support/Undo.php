<?php

namespace App\Support;

use App\Models\Project;
use Inertia\Inertia;

/** Thông báo sau khi xoá kèm nút Hoàn tác: bấm là lấy mục vừa xoá ra khỏi thùng rác (TrashController::restore). */
final class Undo
{
    public static function flash(string $message, Project $project, string $type, int $id): void
    {
        Inertia::flash('toast', [
            'type' => 'success', 'message' => $message,
            'undo' => ['url' => "/projects/{$project->code}/trash/{$type}/{$id}/restore", 'label' => __('trash.undo')],
        ]);
    }
}
