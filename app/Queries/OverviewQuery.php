<?php

namespace App\Queries;

use App\Http\Controllers\Projects\ImportController;
use App\Http\Controllers\Projects\MilestoneController;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use App\Reports\DefectTrends;
use App\Reports\ReleaseReport;
use Illuminate\Support\Collection;

/**
 * Số liệu trang Tổng quan, gộp mọi dự án người dùng vào được. Danh sách nằm trong từng dự án nên mỗi con số trả theo dự án,
 * trình duyệt cộng lại; đếm bằng chính truy vấn của danh sách mà con số mở ra. Vai trò không được xem phần nào thì phần đó là null.
 */
class OverviewQuery
{
    /** Số tháng của biểu đồ bug */
    public const MONTHS = 6;

    private const RUNS = 5;

    private const MILESTONES = 4;

    /** @return array<string, mixed> */
    public static function project(User $user, Project $project): array
    {
        $cases = $user->can('viewRuns', $project) ? ProgressQuery::cases($project) : null;
        $runs = $cases === null ? null : $project->testRuns()->toBase()->selectRaw("count(*) as total, sum(case when status = 'open' then 1 else 0 end) as open")->first();
        $coverage = $user->can('viewRequirements', $project) ? ProgressQuery::coverage($project) : null;
        $tickets = fn (array $filters): int => WorkItemQuery::filtered($project, $user, $filters)->count();

        return [
            'code' => $project->code, 'name' => $project->name,
            'cases' => $cases['total'] ?? null, 'automated' => $cases['automated'] ?? null, 'coverage' => $coverage,
            'open_runs' => $runs === null ? null : (int) $runs->open, 'done_runs' => $runs === null ? null : (int) $runs->total - (int) $runs->open,
            'bugs' => ProgressQuery::openBugs($project), 'months' => DefectTrends::monthly($project, self::MONTHS),
            'attention' => [
                'overdue' => $tickets(['due' => 'overdue']),
                'unconfirmed' => $tickets(['confirm' => 'waiting']),
                'batches' => ImportController::visible($user, $project)->where('status', 'pending_review')->count(),
                'ambiguities' => $coverage === null ? null : NoteQuery::filtered($project, 'ambiguity', ['status' => 'open'])->count(),
            ],
        ];
    }

    /**
     * Các lần chạy gần đây của mọi dự án: đang mở trước, rồi mới nhất.
     *
     * @param  Collection<int, Project>  $projects
     * @return list<array<string, mixed>>
     */
    public static function runs(User $user, Collection $projects): array
    {
        return array_values($projects->filter(fn (Project $p) => $user->can('viewRuns', $p))
            ->flatMap(fn (Project $p) => array_map(fn (array $r) => ['project' => $p->code, ...$r], ProgressQuery::recentRuns($p, self::RUNS)))
            ->sortBy([['status', 'desc'], ['date', 'desc']])->take(self::RUNS)->all());
    }

    /**
     * Mốc release chưa xong, gần ngày phát hành nhất trước.
     *
     * @param  Collection<int, Project>  $projects
     * @return list<array<string, mixed>>
     */
    public static function milestones(User $user, Collection $projects): array
    {
        $visible = $projects->filter(fn (Project $p) => $user->can('viewRuns', $p))->keyBy('id');

        return array_values(Milestone::query()->whereIn('project_id', $visible->keys())->where('status', '!=', 'done')
            ->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->limit(self::MILESTONES)->get()
            ->map(function (Milestone $m) use ($visible): array {
                $project = $visible[$m->project_id];
                $report = ReleaseReport::build($project, $m);

                return ['project' => $project->code, ...MilestoneController::props($m), 'scoped' => $report['scoped'], 'report' => MilestoneController::summary($report)];
            })->all());
    }
}
