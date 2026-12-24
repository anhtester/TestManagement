<?php

namespace App\Queries;

use App\Http\Controllers\Projects\ImportController;
use App\Http\Controllers\Projects\MilestoneController;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Reports\DefectTrends;
use App\Reports\ReleaseReport;
use App\WorkItems\Statuses;
use App\WorkItems\TicketTypes;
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

    /** Số lần chạy mỗi dự án trên biểu đồ */
    private const HISTORY = 12;

    /** Số ticket tối đa trên một trang lịch */
    private const EVENTS = 500;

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
            'modules' => $cases['modules'] ?? [], 'tickets' => self::tickets($user, $project),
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
     * Ticket chưa xong theo loại và theo priority, đếm bằng chính truy vấn của danh sách ticket.
     *
     * @return array{type: list<array{key: string, info: array{name: string, icon: string, color: string}|null, count: int}>, priority: array<string, int>}
     */
    private static function tickets(User $user, Project $project): array
    {
        $rows = WorkItemQuery::filtered($project, $user, ['state' => 'open'])->toBase()->reorder()
            ->selectRaw('coalesce(custom_type, type) as kind, priority, count(*) as total')->groupByRaw('coalesce(custom_type, type), priority')->get();
        $types = TicketTypes::for($project);

        return [
            'type' => array_values($rows->groupBy('kind')->map(fn (Collection $r, string $key): array => ['key' => $key, 'info' => $types->info($key), 'count' => (int) $r->sum('total')])->all()),
            'priority' => $rows->whereNotNull('priority')->groupBy('priority')->map(fn (Collection $r): int => (int) $r->sum('total'))->all(),
        ];
    }

    /**
     * Các lần chạy gần nhất của từng dự án, cũ trước mới sau, cho biểu đồ. Lần chạy chưa có test case thì bỏ.
     *
     * @param  Collection<int, Project>  $projects
     * @return list<array{project: string, name: string, runs: list<array<string, mixed>>}>
     */
    public static function history(User $user, Collection $projects): array
    {
        return array_values($projects->filter(fn (Project $p) => $user->can('viewRuns', $p))
            ->map(fn (Project $p): array => ['project' => $p->code, 'name' => $p->name, 'runs' => array_values(array_reverse(
                array_filter(ProgressQuery::recentRuns($p, self::HISTORY, false), fn (array $r): bool => $r['stats']['total'] > 0),
            ))])->filter(fn (array $p): bool => $p['runs'] !== [])->all());
    }

    /**
     * Lịch: hạn của ticket và ngày phát hành của mốc release, trong khoảng ngày cho trước.
     *
     * @param  Collection<int, Project>  $projects
     * @param  bool  $mine  chỉ ticket giao cho chính người xem
     * @return array{events: list<array<string, mixed>>, more: int} more: số ticket không gửi vì quá nhiều
     */
    public static function calendar(User $user, Collection $projects, string $from, string $to, bool $mine): array
    {
        $byId = $projects->keyBy('id');
        $tickets = WorkItem::query()->whereIn('project_id', $byId->keys())->whereDate('due_date', '>=', $from)->whereDate('due_date', '<=', $to)
            ->when($mine, fn ($q) => $q->where('assignee_id', $user->id));
        $total = (clone $tickets)->count();
        $items = $tickets->orderBy('due_date')->orderBy('id')->limit(self::EVENTS)->get()->map(function (WorkItem $w) use ($byId): array {
            $project = $byId[$w->project_id];
            $w->setRelation('project', $project);
            $status = $w->statuses()->info($w->status);

            return [
                'kind' => 'ticket', 'date' => $w->due_date?->format('Y-m-d'), 'project' => $project->code, 'number' => $w->number, 'key' => $w->key(), 'title' => $w->title,
                'type' => $w->typeKey(), 'type_info' => TicketTypes::for($project)->info($w->typeKey()), 'done' => in_array($w->status, Statuses::for($project)->closedKeys(), true), 'status' => $w->status, 'status_info' => $status,
            ];
        });
        $visible = $projects->filter(fn (Project $p) => $user->can('viewRuns', $p))->pluck('id');
        $milestones = Milestone::query()->whereIn('project_id', $visible)->whereDate('due_on', '>=', $from)->whereDate('due_on', '<=', $to)->orderBy('due_on')->orderBy('id')->get()
            ->map(fn (Milestone $m): array => ['kind' => 'milestone', 'date' => $m->due_on?->format('Y-m-d'), 'project' => $byId[$m->project_id]->code, 'slug' => $m->slug, 'title' => $m->name, 'done' => $m->status === 'done']);

        return ['events' => [...array_values($milestones->all()), ...array_values($items->all())], 'more' => max(0, $total - self::EVENTS)];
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
