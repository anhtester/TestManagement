<?php

namespace App\Console\Commands;

use App\Automation\GitHubFetcher;
use App\Models\AutomationSource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Cron gọi mỗi 5 phút. Dự án đã lưu trữ hoặc đang tạm dừng thì không hỏi. */
#[Signature('automation:fetch')]
#[Description('Lấy kết quả automation từ GitHub Actions của các dự án đã nối repo')]
class FetchAutomation extends Command
{
    public function handle(GitHubFetcher $fetcher): int
    {
        $sources = AutomationSource::query()->where('is_active', true)->whereHas('project')->with(['project', 'editor'])->get();

        foreach ($sources as $source) {
            // một dự án hỏng không được chặn dự án khác
            $done = rescue(fn () => $fetcher->check($source, (int) config('ingest.github.runs_per_check')), null);
            $this->info($source->project->code.': '.match (true) {
                $done === null => 'lỗi, xem log', $done['busy'] => 'đang lấy ở tiến trình khác', $done['error'] !== null => 'lỗi '.$done['error'],
                default => "lấy {$done['imported']}, bỏ qua {$done['skipped']}, lỗi {$done['failed']}",
            });
        }

        return self::SUCCESS;
    }
}
