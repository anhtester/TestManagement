<?php

namespace App\Console\Commands;

use App\Runners\JobService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Job treo cũng được dọn khi có người mở trang hoặc runner hỏi việc; lệnh này để không ai mở trang thì vẫn báo hỏng đúng giờ. */
#[Signature('jobs:sweep')]
#[Description('Kết thúc job giao cho agent đã mất kết nối hoặc quá hạn, xoá nhật ký chạy cũ')]
class SweepAgentJobs extends Command
{
    public function handle(JobService $jobs): int
    {
        $this->info("Job đã kết thúc: {$jobs->sweep()}. Dòng nhật ký đã xoá: {$jobs->prune()}.");

        return self::SUCCESS;
    }
}
