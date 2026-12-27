<?php

namespace App\Queries;

use App\Enums\WorkItemType;
use App\Models\AgentJob;
use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Mục "Liên quan" ở trang chi tiết: từ requirement, test case, ticket, lần chạy đi thẳng sang những mục nối với nó.
 * Chỉ trả nhóm có dữ liệu và người xem mở được. Phần đã có chỗ riêng trên trang (REQ của test case, test case của Story…) không lặp lại.
 *
 * @phpstan-type Group array{kind: string, items: list<array<string, mixed>>, total: int, more: string|null}
 */
final class RelatedItems
{
    /** Số mục hiện sẵn mỗi nhóm */
    private const LIMIT = 10;

    private readonly string $root;

    public function __construct(private readonly Project $project, private readonly User $user)
    {
        $this->root = "/projects/{$project->code}";
    }

    /** @return list<Group> */
    public function requirement(Requirement $r): array
    {
        return $this->groups([
            $this->stories($r->story_id === null ? [] : [$r->story_id]),
            $this->bugs(fn ($q) => $q->whereHas('testCase.requirements', fn ($w) => $w->whereKey($r->id)), 'req_id='.rawurlencode($r->req_id)),
            $this->changeRequests(fn ($q) => $q->whereHas('requirements', fn ($w) => $w->where('req_key', $r->req_id))),
            $this->notes('ambiguity', $r),
            $this->notes('risk', $r),
        ]);
    }

    /** @return list<Group> */
    public function testCase(TestCase $t): array
    {
        $runs = $this->user->can('viewRuns', $this->project);

        return $this->groups([
            $this->stories($this->user->can('viewRequirements', $this->project) ? $t->requirements()->whereNotNull('story_id')->pluck('story_id')->all() : []),
            $this->bugs(fn ($q) => $q->where('test_case_id', $t->id), 'tc_id='.rawurlencode($t->tc_id)),
            $this->tickets('ticket', fn ($q) => $q->whereHas('testCases', fn ($w) => $w->whereKey($t->id))),
            $this->group('suite', TestSuite::query()->where('project_id', $this->project->id)->whereHas('testCases', fn ($w) => $w->whereKey($t->id))->orderBy('name'),
                fn (TestSuite $s) => ['key' => $s->name, 'url' => "{$this->root}/test-cases?suite={$s->id}"]),
            ! $runs ? null : $this->group('automation', AutomationRun::query()->where('project_id', $this->project->id)->whereHas('results', fn ($w) => $w->where('tc_key', $t->tc_id))->orderByDesc('started_at')->orderByDesc('id'),
                fn (AutomationRun $a) => ['key' => $a->setRelation('project', $this->project)->key(), 'title' => $a->name, 'url' => "{$this->root}/automation/{$a->key()}?q=".rawurlencode($t->tc_id), 'at' => $a->started_at->toIso8601String()], limit: 5),
        ]);
    }

    /**
     * Bug: Story có requirement mà bug làm hỏng. Story: bug của mọi test case thuộc nó. Mọi loại: change request, job AI.
     *
     * @return list<Group>
     */
    public function ticket(WorkItem $item): array
    {
        $sees = $this->user->can('viewTestCases', $this->project);
        $groups = [];

        if ($item->type === WorkItemType::Bug && $sees && $this->user->can('viewRequirements', $this->project)) {
            $groups[] = $this->stories($item->bug?->testCase?->requirements()->whereNotNull('story_id')->pluck('story_id')->all() ?? []);
        }

        if ($item->type === WorkItemType::Story && $sees) {
            $groups[] = $this->bugs(fn ($q) => $q->whereHas('testCase', fn ($c) => $c->where(fn ($w) => $w
                ->whereHas('requirements', fn ($r) => $r->where('story_id', $item->id))
                ->orWhereIn('test_cases.id', $item->testCases()->select('test_cases.id')))));
        }

        $groups[] = $this->changeRequests(fn ($q) => $q->where('work_item_id', $item->id));
        $groups[] = $this->jobs(fn ($q) => $q->where('work_item_id', $item->id));

        return $this->groups($groups);
    }

    /** @return list<Group> */
    public function run(TestRun $run): array
    {
        return $this->groups([
            $this->bugs(fn ($q) => $q->where('test_run_id', $run->id)),
            $this->group('run', TestRun::query()->where('project_id', $this->project->id)->where('retest_of_id', $run->id)->orderByDesc('number'),
                fn (TestRun $r) => ['key' => $r->setRelation('project', $this->project)->key(), 'title' => $r->name, 'url' => "{$this->root}/run/{$r->key()}", 'at' => $r->started_at?->toIso8601String()]),
            $this->jobs(fn ($q) => $q->where('test_run_id', $run->id)),
        ]);
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return Group|null
     */
    private function stories(array $ids): ?array
    {
        return $ids === [] ? null : $this->tickets('story', fn ($q) => $q->whereKey($ids));
    }

    /**
     * @param  callable(Builder<covariant Model>): mixed  $where  điều kiện trên chi tiết bug
     * @return Group|null
     */
    private function bugs(callable $where, ?string $filter = null): ?array
    {
        return $this->tickets('bug', fn ($q) => $q->where('type', WorkItemType::Bug)->whereHas('bug', $where(...)), $filter === null ? null : "{$this->root}/tickets/list?type=bug&{$filter}");
    }

    /**
     * @param  callable(Builder<WorkItem>): mixed  $where
     * @return Group|null
     */
    private function tickets(string $kind, callable $where, ?string $more = null): ?array
    {
        $query = WorkItem::query()->where('project_id', $this->project->id)->orderByDesc('number');
        $where($query);

        return $this->group($kind, $query, fn (WorkItem $w) => [
            'key' => "{$this->project->code}-{$w->number}", 'title' => $w->title, 'url' => "{$this->root}/ticket/{$this->project->code}-{$w->number}",
            'status' => $w->status, 'status_info' => $w->setRelation('project', $this->project)->statuses()->info($w->status),
        ], $more);
    }

    /**
     * @param  callable(Builder<ChangeRequest>): mixed  $where
     * @return Group|null
     */
    private function changeRequests(callable $where): ?array
    {
        if (! $this->user->can('viewRequirements', $this->project)) {
            return null;
        }

        $query = ChangeRequest::query()->where('project_id', $this->project->id)->orderByDesc('id');
        $where($query);

        return $this->group('change_request', $query, fn (ChangeRequest $c) => ['key' => $c->code, 'title' => $c->title, 'url' => "{$this->root}/requirements/change-requests/{$c->id}"]);
    }

    /**
     * @param  callable(Builder<AgentJob>): mixed  $where
     * @return Group|null
     */
    private function jobs(callable $where): ?array
    {
        if (! $this->user->can('viewRuns', $this->project)) {
            return null;
        }

        $query = AgentJob::query()->where('project_id', $this->project->id)->orderByDesc('number');
        $where($query);

        return $this->group('job', $query, fn (AgentJob $j) => [
            'key' => $j->setRelation('project', $this->project)->key(), 'title' => $j->agent.($j->model === null ? '' : " · {$j->model}"), 'url' => "{$this->root}/job/{$j->key()}", 'at' => ($j->started_at ?? $j->created_at)?->toIso8601String(),
        ], limit: 5);
    }

    /**
     * AMB, RISK không có liên kết riêng với requirement: lấy những mục nhắc tới đúng mã đó trong nội dung.
     *
     * @return Group|null
     */
    private function notes(string $kind, Requirement $r): ?array
    {
        $fields = ['title', 'impact', 'assumption', 'conclusion', 'description', 'mitigation'];
        $code = '/(?<![\w-])'.preg_quote($r->req_id, '/').'(?![\w-])/u';
        $found = ModuleNote::query()->where('project_id', $this->project->id)->where('kind', $kind)
            ->where(fn ($q) => array_map(fn (string $f) => $q->orWhere($f, 'like', '%'.addcslashes($r->req_id, '%_\\').'%'), $fields))
            ->orderBy('code')->get(['id', 'code', ...$fields])
            ->filter(fn (ModuleNote $n) => preg_match($code, implode("\n", array_filter($n->only($fields), is_string(...)))) === 1)->values();
        $page = $kind === 'ambiguity' ? 'ambiguities' : 'risks';

        return $found->isEmpty() ? null : [
            'kind' => $kind, 'total' => $found->count(), 'more' => null,
            'items' => array_values($found->take(self::LIMIT)->map(fn (ModuleNote $n) => $this->item(['key' => $n->code, 'title' => $n->title, 'url' => "{$this->root}/requirements/{$page}?open=".rawurlencode($n->code)]))->all()),
        ];
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  callable(T): array<string, mixed>  $present
     * @return Group|null
     */
    private function group(string $kind, Builder $query, callable $present, ?string $more = null, int $limit = self::LIMIT): ?array
    {
        $rows = $query->limit($limit + 1)->get();

        if ($rows->isEmpty()) {
            return null;
        }

        return [
            'kind' => $kind, 'items' => array_values($rows->take($limit)->map(fn (Model $m) => $this->item($present($m)))->all()),
            'total' => $rows->count() <= $limit ? $rows->count() : $query->toBase()->getCountForPagination(), 'more' => $more,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function item(array $item): array
    {
        return [...['key' => '', 'title' => null, 'url' => '', 'at' => null, 'status' => null, 'status_info' => null], ...$item];
    }

    /**
     * @param  array<int, Group|null>  $groups
     * @return list<Group>
     */
    private function groups(array $groups): array
    {
        return array_values(array_filter($groups));
    }
}
