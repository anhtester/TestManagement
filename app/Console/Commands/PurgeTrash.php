<?php

namespace App\Console\Commands;

use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\WorkItem;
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
    public function handle(UploadService $uploads): int
    {
        $uploads->prune(); // file tải lên dở đã quá hạn
        $total = 0;

        foreach ([Requirement::class, TestCase::class, ModuleNote::class, TestRun::class, AutomationRun::class, WorkItem::class, Milestone::class, TestSuite::class, Checklist::class, ChangeRequest::class] as $model) {
            $model::query()->dueForPurge()->chunkById(200, function ($items) use (&$total): void {
                foreach ($items as $item) {
                    $id = match (true) {
                        $item instanceof TestCase => $item->tc_id,
                        $item instanceof Requirement => $item->req_id,
                        $item instanceof ModuleNote => $item->code,
                        default => $item->key(),
                    };
                    $item->purge();
                    activity('trash')->performedOn($item)->event('purged')
                        ->withProperties(['id' => $id])->log('purged');
                    $total++;
                }
            });
        }

        $this->info("Đã xoá vĩnh viễn: {$total}");

        return self::SUCCESS;
    }
}
