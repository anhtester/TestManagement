<?php

namespace App\Console\Commands;

use App\Automation\ReportStore;
use App\Models\Attachment;
use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Support\SecureUpload;
use App\TestRuns\UploadService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Xoá vĩnh viễn mục đã nằm trong thùng rác quá 30 ngày (HasTrash::TRASH_DAYS):
 * bỏ toàn bộ nội dung và lịch sử phiên bản, chỉ giữ ID + người xoá + thời điểm để ID không bị cấp lại.
 */
#[Signature('trash:purge')]
#[Description('Xoá vĩnh viễn test case, requirement, AMB, RISK, ticket, lần chạy trong thùng rác quá 30 ngày')]
class PurgeTrash extends Command
{
    public function handle(UploadService $uploads, ReportStore $reports): int
    {
        $uploads->prune(); // file tải lên dở đã quá hạn
        $reports->prune(); // report Allure vượt số lần chạy được giữ
        $total = 0;

        foreach ([Requirement::class, TestCase::class, ModuleNote::class, ProjectDocument::class, TestRun::class, AutomationRun::class, WorkItem::class, Milestone::class, TestSuite::class, Checklist::class, ChangeRequest::class] as $model) {
            $model::query()->dueForPurge()->chunkById(200, function ($items) use (&$total): void {
                foreach ($items as $item) {
                    $id = match (true) {
                        $item instanceof TestCase => $item->tc_id,
                        $item instanceof Requirement => $item->req_id,
                        $item instanceof ModuleNote => $item->code,
                        $item instanceof ProjectDocument => $item->path,
                        default => $item->key(),
                    };
                    $item->purge();
                    activity('trash')->performedOn($item)->event('purged')
                        ->withProperties(['id' => $id])->log('purged');
                    $total++;
                }
            });
        }

        $total += $this->purgeExtras();
        $this->info("Đã xoá vĩnh viễn: {$total}");

        return self::SUCCESS;
    }

    /**
     * Comment, đính kèm, evidence, nhãn không có mã cần giữ: quá hạn thì xoá hẳn, cả file trên đĩa.
     * Đính kèm của comment đã xoá đi theo comment.
     */
    private function purgeExtras(): int
    {
        $before = now()->subDays(TestCase::TRASH_DAYS);
        $total = 0;
        $dropFiles = function ($attachments): void {
            foreach ($attachments as $a) {
                SecureUpload::delete($a->path);
                $a->forceDelete();
            }
        };

        WorkItemComment::onlyTrashed()->where('deleted_at', '<', $before)->chunkById(200, function ($comments) use (&$total, $dropFiles): void {
            foreach ($comments as $comment) {
                $dropFiles(Attachment::withTrashed()->where('attachable_type', $comment->getMorphClass())->where('attachable_id', $comment->id)->get());
                $comment->forceDelete();
                $total++;
            }
        });
        Attachment::onlyTrashed()->where('deleted_at', '<', $before)->chunkById(200, function ($attachments) use (&$total, $dropFiles): void {
            $dropFiles($attachments);
            $total += $attachments->count();
        });
        $total += Label::onlyTrashed()->where('deleted_at', '<', $before)->forceDelete();

        return $total;
    }
}
