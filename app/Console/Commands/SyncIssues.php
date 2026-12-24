<?php

namespace App\Console\Commands;

use App\Integrations\IssueSync;
use App\Models\IssueTracker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Việc nền mỗi 5 phút. Dự án đã xoá hoặc đang tạm dừng thì không hỏi. */
#[Signature('issues:sync')]
#[Description('Đồng bộ ticket với issue của Jira, GitLab, GitHub')]
class SyncIssues extends Command
{
    public function handle(IssueSync $sync): int
    {
        foreach (IssueTracker::query()->where('is_active', true)->whereHas('project')->with(['project', 'editor'])->get() as $tracker) {
            // một dự án hỏng không được chặn dự án khác
            $done = rescue(fn () => $sync->sync($tracker), null);
            $this->info("{$tracker->project->code} {$tracker->name()}: ".match (true) {
                $done === null => 'lỗi, xem log', $done['busy'] => 'đang chạy ở tiến trình khác', $done['error'] !== null => 'lỗi '.$done['error'],
                default => "gửi {$done['pushed']}, nhập {$done['imported']}, đổi trạng thái {$done['updated']}",
            });
        }

        return self::SUCCESS;
    }
}
