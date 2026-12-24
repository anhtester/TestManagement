<?php

namespace App\Http\Controllers;

use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\Search;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Ctrl+K: tìm dự án, ticket, requirement, test case, AMB, RISK, tài liệu, kế hoạch, lần chạy trong mọi dự án người dùng được xem.
 * Dự án đang mở đứng trước; gõ đúng mã thì mục đó đứng đầu.
 */
class SearchController extends Controller
{
    /** Số mục tối đa của mỗi loại */
    private const LIMIT = 6;

    /** Số dự án tối đa có trang trong Tìm nhanh: quyền phải hỏi từng dự án */
    private const PROJECTS = 50;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'project' => ['nullable', 'string', 'max:20'],
        ]);
        $user = $request->user();
        $words = Search::words($data['q']);
        /** @var Collection<int, Project> $projects */
        $projects = $user->accessibleProjects()->orderBy('code')->get()->keyBy('id');
        $current = (int) $projects->firstWhere('code', $data['project'] ?? '')?->id;
        $exact = mb_strtoupper(trim($data['q']));

        if ($words === []) {
            return response()->json(['data' => []]);
        }

        $visible = ['project.view' => [], 'requirement.view' => [], 'test_case.view' => []];

        foreach ($visible as $permission => $_) {
            $visible[$permission] = $this->visible($user, $projects, $permission);
        }

        // [câu truy vấn, quyền cần có, cột mã, cột tên, trang mở ra, cột ghép vào cuối địa chỉ (mặc định là mã)]
        $kinds = [
            'requirement' => [Requirement::query()->toBase(), 'requirement.view', 'req_id', 'title', 'requirements?open='],
            'test_case' => [TestCase::query()->toBase(), 'test_case.view', 'tc_id', 'scenario', 'test-cases?open='],
            'ambiguity' => [ModuleNote::query()->where('kind', 'ambiguity')->toBase(), 'requirement.view', 'code', 'title', 'requirements/ambiguities?open='],
            'risk' => [ModuleNote::query()->where('kind', 'risk')->toBase(), 'requirement.view', 'code', 'title', 'requirements/risks?open='],
            'document' => [ProjectDocument::query()->toBase(), 'requirement.view', 'path', 'title', 'requirements/documents?open='],
            'change_request' => [ChangeRequest::query()->toBase(), 'requirement.view', 'code', 'title', 'requirements/change-requests/', 'id'],
            'milestone' => [Milestone::query()->toBase(), 'test_case.view', 'slug', 'name', 'plans/'],
            'checklist' => [Checklist::query()->toBase(), 'test_case.view', 'code', 'title', 'plans/checklists/', 'id'],
            // bộ test không có mã, chỉ có trang danh sách
            'test_suite' => [TestSuite::query()->toBase(), 'test_case.view', 'name', 'description', 'plans/suites', null],
        ];
        $groups = ['project' => $this->findProjects($projects, $words), 'work_item' => $this->tickets($projects, $visible['project.view'], $current, $words, $exact)];

        foreach ($kinds as $kind => $spec) {
            [$query, $permission, $key, $title, $page] = $spec;
            $end = array_key_exists(5, $spec) ? $spec[5] : 'item_key';
            [$rows, $more] = $this->find($query, $visible[$permission], $current, $words, $exact, $key, $title);
            $groups[$kind] = [
                'items' => array_map(fn (stdClass $row) => [
                    'key' => (string) $row->item_key,
                    'title' => mb_substr((string) $row->item_title, 0, 300),
                    'project' => $projects[$row->project_id]->code,
                    'url' => "/projects/{$projects[$row->project_id]->code}/{$page}".($end === null ? '' : rawurlencode((string) $row->{$end})),
                ], $rows),
                'more' => $more,
            ];
        }

        $groups['test_run'] = $this->runs(TestRun::query()->toBase(), 'R', 'run', $projects, $visible['test_case.view'], $current, $words, $exact);
        $groups['automation_run'] = $this->runs(AutomationRun::query()->toBase(), 'A', 'automation', $projects, $visible['test_case.view'], $current, $words, $exact);

        return response()->json(['data' => array_filter($groups, fn (array $group) => $group['items'] !== [])]);
    }

    /**
     * Dự án người dùng mở được và quyền quyết định trang nào mở được (PageAbilities ở lib/project-tabs.ts), để Tìm nhanh
     * tìm ra trang của dự án khi đang đứng ngoài dự án. Hỏi một lần mỗi khi mở ô tìm.
     */
    public function projects(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => $user->accessibleProjects()->orderBy('code')->limit(self::PROJECTS)->get()->map(fn (Project $p) => [
            'code' => $p->code,
            'name' => $p->name,
            'can' => [
                'viewRequirements' => $user->can('viewRequirements', $p), 'viewTestCases' => $user->can('viewTestCases', $p),
                'viewChats' => $user->can('viewChats', $p), 'viewAudit' => $user->can('viewAudit', $p), 'update' => $user->can('update', $p),
                'tokens' => $user->can('createToken', $p) || $user->can('trustToken', $p), 'manageRunners' => $user->can('manageRunners', $p),
            ],
        ])->all()]);
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return list<int>
     */
    private function visible(User $user, Collection $projects, string $permission): array
    {
        return array_values($projects->filter(fn (Project $p) => $user->canInProject($p, $permission))->map(fn (Project $p) => $p->id)->all());
    }

    /**
     * Ticket mọi loại: tìm theo mã, mã STORY-…, tiêu đề, mô tả.
     *
     * @param  Collection<int, Project>  $projects
     * @param  list<int>  $projectIds
     * @param  list<string>  $words
     * @return array{items: list<array<string, string|null>>, more: bool}
     */
    private function tickets(Collection $projects, array $projectIds, int $current, array $words, string $exact): array
    {
        $rows = WorkItem::query()->toBase()->whereIn('project_id', $projectIds)
            ->orderByRaw('case when project_id = ? then 0 else 1 end', [$current])->orderBy('project_id')->orderByDesc('number')
            ->select(['id', 'project_id', 'number', 'external_code', 'title', 'description'])->cursor();
        $inTitle = $inText = [];

        foreach ($rows as $row) {
            $code = $projects[$row->project_id]->code;
            $key = "{$code}-{$row->number}";
            $item = ['key' => $row->external_code === null ? $key : "{$key} · {$row->external_code}", 'title' => mb_substr((string) $row->title, 0, 300), 'project' => $code, 'url' => "/projects/{$code}/ticket/{$key}"];

            // gõ đúng mã thì mục đó đứng đầu; khớp ở tên đứng trước khớp ở mô tả
            if (in_array($exact, [$key, $row->external_code], true)) {
                array_unshift($inTitle, $item);
            } elseif (Search::matches($words, $key, $row->external_code, $row->title)) {
                $inTitle[] = $item;
            } elseif (count($inText) <= self::LIMIT && Search::matches($words, $key, $row->external_code, $row->title, $row->description)) {
                $inText[] = $item;
            }
        }

        $found = [...$inTitle, ...$inText];

        return ['items' => array_slice($found, 0, self::LIMIT), 'more' => count($found) > self::LIMIT];
    }

    /**
     * Lần chạy tay và automation: tìm theo mã, tên, mã run_… hoặc mã trên CI
     *
     * @param  Collection<int, Project>  $projects
     * @param  list<int>  $projectIds
     * @param  list<string>  $words
     * @return array{items: list<array<string, string|null>>, more: bool}
     */
    private function runs(Builder $query, string $letter, string $page, Collection $projects, array $projectIds, int $current, array $words, string $exact): array
    {
        $found = [];

        foreach ($query->whereIn('project_id', $projectIds)
            ->orderByRaw('case when project_id = ? then 0 else 1 end', [$current])->orderByDesc('number')->get(['project_id', 'number', 'name', 'external_code']) as $row) {
            $code = $projects[$row->project_id]->code;
            $key = "{$code}-{$letter}{$row->number}";

            if (Search::matches($words, $key, $row->external_code, $row->name)) {
                $item = ['key' => $row->external_code === null ? $key : "{$key} · {$row->external_code}", 'title' => $row->name, 'project' => $code, 'url' => "/projects/{$code}/{$page}/{$key}"];
                $exact === $key ? array_unshift($found, $item) : $found[] = $item;
            }
        }

        return ['items' => array_slice($found, 0, self::LIMIT), 'more' => count($found) > self::LIMIT];
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @param  list<string>  $words
     * @return array{items: list<array<string, string|null>>, more: bool}
     */
    private function findProjects(Collection $projects, array $words): array
    {
        $found = $projects->filter(fn (Project $p) => Search::matches($words, $p->code, $p->name))->values();

        return [
            'items' => array_values($found->take(self::LIMIT)->map(fn (Project $p) => ['key' => $p->code, 'title' => $p->name, 'project' => null, 'url' => "/projects/{$p->code}"])->all()),
            'more' => $found->count() > self::LIMIT,
        ];
    }

    /**
     * So chữ bằng PHP (Search: không dấu, không phân biệt đ / d), đủ số mục thì dừng.
     *
     * @param  list<int>  $projectIds
     * @param  list<string>  $words
     * @param  literal-string  $key
     * @param  literal-string  $title
     * @return array{0: list<stdClass>, 1: bool} các dòng khớp, và còn nữa hay không
     */
    private function find(Builder $query, array $projectIds, int $current, array $words, string $exact, string $key, string $title): array
    {
        $rows = $query->whereIn('project_id', $projectIds)
            ->orderByRaw("case when {$key} = ? then 0 when project_id = ? then 1 else 2 end", [$exact, $current])
            ->orderBy('project_id')->orderByRaw("length({$key})")->orderBy($key)
            ->select(['id', 'project_id', "{$key} as item_key", "{$title} as item_title"])->cursor();
        $found = [];

        foreach ($rows as $row) {
            if (! Search::matches($words, $row->item_key, $row->item_title)) {
                continue;
            }

            if (count($found) === self::LIMIT) {
                return [$found, true];
            }

            $found[] = $row;
        }

        return [$found, false];
    }
}
