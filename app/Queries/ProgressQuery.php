<?php

namespace App\Queries;

use App\Enums\RequirementStatus;
use App\Enums\WorkItemType;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\TestRuns\TestRunService;
use App\WorkItems\Statuses;
use App\WorkItems\TicketTypes;
use Illuminate\Support\Facades\DB;

/**
 * Số liệu tiến độ (docs/PLAN.md mục 4, hạng mục 10). Mỗi test case tính một lần, theo kết quả gần nhất; Deprecated không tính.
 *
 * @phpstan-type Counts array<string, int>
 */
class ProgressQuery
{
    public const EMPTY = ['pass' => 0, 'fail' => 0, 'blocked' => 0, 'skipped' => 0, 'untested' => 0, 'total' => 0];

    /**
     * Kết quả gần nhất của mọi test case đang dùng, gộp theo module.
     *
     * @return array{total: Counts, automated: int, modules: list<array{prefix: string, name: string, counts: Counts}>}
     */
    public static function cases(Project $project): array
    {
        $latest = LatestResults::for($project);
        $total = self::EMPTY;
        $byModule = [];
        $automated = 0;
        $scripts = array_fill_keys(DB::table('automation_results')->join('automation_runs', 'automation_runs.id', '=', 'automation_results.automation_run_id')
            ->where('project_id', $project->id)->whereNull('deleted_at')->whereNotNull('tc_key')->distinct()->pluck('tc_key')->all(), true);

        foreach (TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->toBase()->get(['id', 'module_id', 'tc_id']) as $case) {
            $kind = $latest->get((int) $case->id)->result ?? 'untested';
            $byModule[$case->module_id] ??= self::EMPTY;
            $byModule[$case->module_id][$kind]++;
            $byModule[$case->module_id]['total']++;
            $total[$kind]++;
            $total['total']++;
            $automated += isset($scripts[$case->tc_id]) ? 1 : 0; // đã có script gửi kết quả về, giống tab Automation và báo cáo
        }

        return [
            'total' => $total, 'automated' => $automated,
            'modules' => array_values($project->modules()->whereKey(array_keys($byModule))->get()
                ->map(fn (Module $m) => ['prefix' => $m->prefix, 'name' => $m->name, 'counts' => $byModule[$m->id]])->all()),
        ];
    }

    /** @return array{total: int, covered: int} requirement đang dùng và số đã có test case */
    public static function coverage(Project $project): array
    {
        $query = Requirement::query()->where('project_id', $project->id)->where('status', '!=', RequirementStatus::Deprecated);

        return ['total' => (clone $query)->count(), 'covered' => $query->whereHas('testCases', RequirementQuery::inUse(...))->count()];
    }

    /** @return array{total: int, severity: array<string, int>} */
    public static function openBugs(Project $project): array
    {
        $counts = DB::table('work_items')->leftJoin('bug_details', 'bug_details.work_item_id', '=', 'work_items.id')
            ->where('project_id', $project->id)->where('type', WorkItemType::Bug->value)->whereNotIn('status', Statuses::for($project)->closedKeys())->whereNull('deleted_at')
            ->groupBy('severity')->select(['severity', DB::raw('count(*) as total')])->get();

        return [
            'total' => (int) $counts->sum('total'),
            'severity' => $counts->whereNotNull('severity')->mapWithKeys(fn ($r) => [(string) $r->severity => (int) $r->total])->all(),
        ];
    }

    /**
     * @param  bool  $openFirst  lần chạy đang mở đứng trước; false: chỉ theo ngày, cho biểu đồ
     * @return list<array<string, mixed>>
     */
    public static function recentRuns(Project $project, int $limit = 5, bool $openFirst = true): array
    {
        $runs = TestRun::query()->where('project_id', $project->id)->with('module')
            // lần chạy vừa tạo chưa có giờ bắt đầu: lấy giờ tạo, như danh sách lần chạy, không thì nó xếp cuối và rớt khỏi danh sách
            ->when($openFirst, fn ($q) => $q->orderByRaw("case when status = 'open' then 0 else 1 end"))->orderByRaw('coalesce(started_at, created_at) desc')->orderByDesc('id')->limit($limit)->get();
        $stats = TestRunService::stats(array_values(array_map(intval(...), $runs->modelKeys())));

        return array_values($runs->map(fn (TestRun $r) => [
            'number' => $r->number, 'key' => "{$project->code}-R{$r->number}", 'name' => $r->name, 'platform' => $r->platform->value, 'status' => $r->status,
            'module' => $r->module?->name, 'date' => ($r->started_at ?? $r->created_at)?->toIso8601String(), 'stats' => $stats[$r->id],
        ])->all());
    }

    /**
     * Việc đang chờ một người: test case được giao mà chưa chạy, ticket được giao mà chưa xong.
     *
     * @param  list<int>  $projectIds  project người đó còn vào được
     * @return array{runs: list<array<string, mixed>>, tickets: list<array<string, mixed>>, tickets_by: array<string, int>} tickets_by: số ticket theo mã dự án
     */
    public static function workOf(User $user, array $projectIds): array
    {
        $runs = DB::table('test_results')->join('test_runs', 'test_runs.id', '=', 'test_results.test_run_id')->join('projects', 'projects.id', '=', 'test_runs.project_id')
            ->whereIn('test_runs.project_id', $projectIds)->where('assignee_id', $user->id)->whereNull('result')->where('test_runs.status', 'open')->whereNull('test_runs.deleted_at')
            ->groupBy('test_runs.id', 'test_runs.number', 'test_runs.name', 'projects.code')->orderByDesc('test_runs.id')->limit(8)
            ->select(['test_runs.number', 'test_runs.name', 'projects.code', DB::raw('count(*) as total')])->get();
        $tickets = WorkItem::query()->whereIn('project_id', $projectIds)->where('assignee_id', $user->id)->open();

        return [
            'runs' => array_values($runs->map(fn ($r) => ['project' => $r->code, 'number' => (int) $r->number, 'key' => "{$r->code}-R{$r->number}", 'name' => $r->name, 'count' => (int) $r->total])->all()),
            'tickets_by' => (clone $tickets)->join('projects', 'projects.id', '=', 'work_items.project_id')->toBase()->reorder()->groupBy('projects.code')
                ->selectRaw('projects.code, count(*) as total')->pluck('total', 'code')->map(fn ($n) => (int) $n)->all(),
            'tickets' => array_values($tickets->with('project')->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('sort_order')->limit(8)->get()
                ->map(fn (WorkItem $w) => [
                    'project' => $w->project->code, 'number' => $w->number, 'key' => $w->key(), 'type' => $w->typeKey(), 'type_info' => TicketTypes::for($w->project)->info($w->typeKey()), 'title' => $w->title,
                    'status' => $w->status, 'status_info' => $w->statuses()->info($w->status), 'due_date' => $w->due_date?->format('Y-m-d'),
                ])->all()),
        ];
    }
}
