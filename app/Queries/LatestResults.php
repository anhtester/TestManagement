<?php

namespace App\Queries;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kết quả gần nhất của từng test case, theo lúc chạy (không theo lúc nhập: báo cáo cũ nhập sau vẫn là kết quả cũ).
 * Lần chạy trong thùng rác không tính.
 */
class LatestResults
{
    /**
     * @param  list<int>|null  $caseIds  null: cả project
     * @param  Milestone|null  $milestone  chỉ tính lần chạy gắn vào mốc, và lần chạy không gắn mốc nào từ ngày mốc bắt đầu
     * @param  bool  $skipSkipped  Skipped không thay kết quả thật có trước đó (luật của checklist)
     * @param  string|null  $environment  chỉ tính lần chạy trên môi trường này (độ phủ theo môi trường, đợt 5)
     * @return Collection<int, object{test_case_id: int, result: string, executed_at: string|null, run_number: int, result_id: int}> theo id test case
     */
    public static function for(Project $project, ?array $caseIds = null, ?Milestone $milestone = null, bool $skipSkipped = false, ?string $environment = null): Collection
    {
        $latest = [];
        $rows = DB::table('test_results')->join('test_runs', 'test_runs.id', '=', 'test_results.test_run_id')
            ->where('test_runs.project_id', $project->id)->whereNull('test_runs.deleted_at')->whereNotNull('test_results.result')
            ->when($caseIds !== null, fn ($q) => $q->whereIn('test_results.test_case_id', $caseIds))
            ->when($environment !== null, fn ($q) => $q->where('test_runs.environment', $environment))
            ->when($milestone, fn ($q, $m) => $q->where(fn ($w) => $w->where('test_runs.milestone_id', $m->id)->orWhere(fn ($x) => $x->whereNull('test_runs.milestone_id')
                ->when($m->starts_on, fn ($y, $from) => $y->where('test_results.executed_at', '>=', self::dayStart($from))))))
            ->orderBy('test_results.executed_at')->orderBy('test_results.id')
            ->select(['test_results.test_case_id', 'test_results.result', 'test_results.executed_at', 'test_runs.number as run_number', 'test_results.id as result_id']);

        foreach ($rows->cursor() as $row) {
            if ($skipSkipped && $row->result === 'skipped' && isset($latest[(int) $row->test_case_id])) {
                continue;
            }

            $latest[(int) $row->test_case_id] = $row;
        }

        /** @var Collection<int, object{test_case_id: int, result: string, executed_at: string|null, run_number: int, result_id: int}> */
        return new Collection($latest);
    }

    /** Đầu ngày theo giờ của đội (config app.local_timezone), đổi ra UTC như trong cơ sở dữ liệu */
    public static function dayStart(CarbonInterface $day): CarbonInterface
    {
        return now()->parse($day->format('Y-m-d'), (string) config('app.local_timezone'))->utc();
    }

    /**
     * Các lần chạy gần đây của một test case, mới nhất trước.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(Project $project, int $caseId, int $limit = 10): array
    {
        return array_values(TestRun::query()->where('project_id', $project->id)
            ->join('test_results', 'test_results.test_run_id', '=', 'test_runs.id')
            ->where('test_results.test_case_id', $caseId)->whereNotNull('test_results.result')
            ->orderByDesc('test_results.executed_at')->orderByDesc('test_results.id')->limit($limit)->toBase()
            ->get(['test_runs.number', 'test_runs.name', 'test_results.result', 'test_results.failed_step', 'test_results.executed_at'])
            ->map(fn ($r) => [
                'run' => (int) $r->number, 'key' => "{$project->code}-R{$r->number}", 'name' => $r->name, 'result' => $r->result,
                'failed_step' => $r->failed_step, 'executed_at' => $r->executed_at === null ? null : now()->parse($r->executed_at)->toIso8601String(),
            ])->all());
    }
}
