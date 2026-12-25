<?php

namespace App\Console\Commands;

use App\Automation\ReportStore;
use App\Models\TestCase;
use App\TestRuns\UploadService;
use App\Trash\TrashPurger;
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
    public function handle(UploadService $uploads, ReportStore $reports, TrashPurger $trash): int
    {
        $uploads->prune(); // file tải lên dở đã quá hạn
        $reports->prune(); // report Allure vượt số lần chạy được giữ
        $total = $trash->olderThan(now()->subDays(TestCase::TRASH_DAYS));
        $this->info("Đã xoá vĩnh viễn: {$total}");

        return self::SUCCESS;
    }
}
