<?php

namespace App\Http\Controllers\Projects;

use App\Automation\EvidenceStore;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\Resolution;
use App\Enums\RetestResult;
use App\Enums\Severity;
use App\Enums\WorkItemType;
use App\Export\TicketExporter;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\BugDetail;
use App\Models\BugRetest;
use App\Models\IssueLink;
use App\Models\IssueTracker;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\SavedFilter;
use App\Models\TestCase;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Models\WorkItemLink;
use App\Notify\NoticePresenter;
use App\Queries\LatestResults;
use App\Queries\RelatedItems;
use App\Queries\RequirementQuery;
use App\Queries\WorkItemQuery;
use App\Support\EditGuard;
use App\Support\ListPage;
use App\Support\Preferences;
use App\Support\Search;
use App\Support\Sort;
use App\Support\Undo;
use App\WorkItems\BugDefaults;
use App\WorkItems\InlineImages;
use App\WorkItems\Mentions;
use App\WorkItems\Statuses;
use App\WorkItems\TicketText;
use App\WorkItems\TicketTypes;
use App\WorkItems\WorkItemAccess;
use App\WorkItems\WorkItemService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Ticket của project (docs/PLAN.md mục 4.1): Kanban, backlog, danh sách, chi tiết. Mọi thành viên xem được. */
class TicketController extends Controller
{
    /** Số thẻ tối đa của một cột Kanban; còn lại xem ở Danh sách */
    private const COLUMN_LIMIT = 100;

    private const BACKLOG_LIMIT = 500;

    /** Trường chữ tự do: quét mật khẩu, token trước khi lưu */
    private const TEXTS = ['title' => 1, 'description' => 1, 'environment' => 1, 'build' => 1, 'steps' => 1, 'expected' => 1, 'actual' => 1];

    public function __construct(private WorkItemService $tickets) {}

    public function board(Request $request, Project $project): Response
    {
        [$access, $filters] = $this->open($request, $project);

        return Inertia::render('projects/tickets/board', [
            ...$this->shared($access, $filters),
            'columns' => fn () => Statuses::for($project)->all->map(function (TicketStatus $status) use ($access, $filters): array {
                $query = $this->visible($access, $filters)->where('status', $status->key);
                $total = (clone $query)->count();
                // cột nhóm Xong dài mãi: chỉ giữ việc vừa xong
                $query = $status->category === 'done'
                    ? $query->orderByDesc('resolved_at')->orderByDesc('number') : $query->orderBy('sort_order')->orderBy('number');

                return ['status' => $status->key, 'total' => $total, 'cards' => $this->cards($query->limit(self::COLUMN_LIMIT), $access)];
            })->values()->all(),
        ]);
    }

    public function backlog(Request $request, Project $project): Response
    {
        [$access, $filters] = $this->open($request, $project);
        $query = fn () => $this->visible($access, $filters)->open();

        return Inertia::render('projects/tickets/backlog', [
            ...$this->shared($access, $filters),
            'cards' => fn () => $this->cards($query()->orderBy('sort_order')->orderBy('number')->limit(self::BACKLOG_LIMIT), $access),
            'total' => fn () => $query()->count(),
        ]);
    }

    public function list(Request $request, Project $project): Response
    {
        [$access, $filters] = $this->open($request, $project);

        return Inertia::render('projects/tickets/list', [
            ...$this->shared($access, $filters),
            // nút Chọn tất cả của thanh sửa hàng loạt: chỉ hỏi khi bấm
            'allKeys' => Inertia::optional(fn () => WorkItemQuery::filtered($project, $access->user, $filters)->orderByDesc('number')->limit(self::BULK_MAX)->pluck('number')),
            // chưa ticket nào đặt hạn thì danh sách không hiện cột Hạn
            'usesDue' => fn () => WorkItem::query()->where('project_id', $project->id)->whereNotNull('due_date')->exists(),
            'items' => function () use ($request, $access, $filters): array {
                $page = ListPage::clamp($request, fn () => Sort::apply(WorkItemQuery::filtered($access->project, $access->user, $filters), $request, WorkItemQuery::sortColumns($access->project))
                    ->orderByDesc('number')->paginate(Preferences::perPage($request), ['id'])->appends($request->except('page')));
                $cards = collect($this->cards(WorkItem::query()->whereKey(collect($page->items())->pluck('id')), $access))->keyBy('id');

                return [...$page->toArray(), 'data' => collect($page->items())->map(fn (WorkItem $i) => $cards[$i->id])->all()];
            },
        ]);
    }

    /** Xuất ticket đang lọc: Excel, CSV mọi loại; Markdown là các bug ra BUG_*.md, nhập lại được */
    public function export(Request $request, Project $project): HttpResponse
    {
        [$access, $filters] = $this->open($request, $project);
        $format = $request->validate(['format' => ['required', Rule::in(TicketExporter::FORMATS)]])['format'];
        set_time_limit(120);

        return (new TicketExporter($project, $access->has('test_case.view')))->download(WorkItemQuery::filtered($project, $access->user, $filters), $format, $filters);
    }

    public function show(Request $request, Project $project, int $number): Response
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        NoticePresenter::markSeen($request->user(), 'work_item_id', $item->id);
        $item->load(['parent', 'module', 'milestone', 'assignee', 'reporter', 'labels', 'watchers', 'attachments', 'batch', 'children.assignee']);
        $canEdit = $access->edit($item);

        return Inertia::render('projects/tickets/show', [
            ...$this->shared($access, []),
            'ticket' => fn () => [
                ...$this->card($item, $access),
                'description' => $item->description,
                'seen' => EditGuard::marks(self::values($item)),
                'external_code' => $item->external_code,
                'source' => $item->source,
                'agent' => $item->batch?->agent,
                'milestone' => $item->milestone ? ['id' => $item->milestone->id, 'slug' => $item->milestone->slug, 'name' => $item->milestone->name] : null,
                'module' => $item->module ? ['id' => $item->module->id, 'prefix' => $item->module->prefix, 'name' => $item->module->name] : null,
                'reporter' => $this->person($item->reporter),
                'created_at' => $item->created_at?->toIso8601String(),
                'updated_at' => $item->updated_at?->toIso8601String(),
                'resolved_at' => $item->resolved_at?->toIso8601String(),
                'watchers' => $item->watchers->sortBy('name')->map(fn (User $u) => $u->name)->values(),
                'watching' => $item->watchers->contains('id', $access->user->id),
                'attachments' => $item->attachments->map(fn (Attachment $a) => $a->present($project, $access->user, $canEdit)),
                'children' => $item->children->map(fn (WorkItem $c) => $this->card($c, $access)),
                'can' => [
                    'edit' => $canEdit, 'delete' => $access->delete($item), 'comment' => $access->comment(), 'watch' => $access->participates(),
                    'link_requirement' => $access->has('requirement.edit'), 'link_test_case' => $access->has('test_case.edit'),
                    'close' => $access->transition($item, $item->statuses()->closed()),
                ],
            ],
            'links' => fn () => $this->links($item),
            'related' => fn () => (new RelatedItems($project, $access->user))->ticket($item),
            'issues' => fn () => $this->issues($item),
            // nơi quản lý issue đang nối: chỉ người sửa được ticket mới cần, để tạo hay nối issue
            'trackers' => fn () => $canEdit ? IssueTracker::query()->where('project_id', $project->id)->where('is_active', true)->orderBy('id')->get()
                ->map(fn (IssueTracker $t): array => ['provider' => $t->provider, 'target' => $t->target])->all() : [],
            // nhiều comment: chỉ gửi các luồng mới nhất, bấm Xem thêm mới tải hết (?comments=all)
            'comments' => fn () => $this->comments($item, $access, $request->query('comments') === 'all'),
            'testing' => fn () => $this->testing($item, $access),
            'bug' => fn () => $item->type === WorkItemType::Bug ? $this->bug($item, $access) : null,
            // Epic chọn được cho Story, Task, Bug; ticket cha chọn được cho Subtask thì tìm qua candidates
            'parentOptions' => fn () => $item->type === WorkItemType::Epic || $item->type === WorkItemType::Subtask ? [] : $this->epics($project),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $access = $this->access($request, $project);
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in([...WorkItemType::values(), ...TicketTypes::for($project)->keys()])],
            'title' => ['required', 'string', 'max:500'],
            // bug mở từ kết quả automation: chép evidence của kết quả đó sang ticket
            'automation_result_id' => ['nullable', 'integer'],
            ...$this->rules(),
        ]);
        $source = isset($data['automation_result_id']) && $request->user()->can('viewRuns', $project)
            ? AutomationResult::query()->whereHas('run', fn ($q) => $q->where('project_id', $project->id))->whereKey((int) $data['automation_result_id'])->first() : null;
        unset($data['automation_result_id']);
        abort_unless($access->create(TicketTypes::for($project)->base($data['type']) ?? WorkItemType::Task, $data['status'] ?? null), 403);
        TicketText::check($request, array_intersect_key($data, self::TEXTS));

        $item = $this->tickets->create($project, $request->user(), $data, $this->mentions($request));
        $source !== null && app(EvidenceStore::class)->copyTo($source, $item, $request->user());
        $url = "/projects/{$project->code}/ticket/{$item->key()}";
        $stay = $request->boolean('stay');
        // ở lại trang cũ: kèm nút mở, vì ticket mới có thể không khớp bộ lọc đang bật
        Inertia::flash('toast', ['type' => 'success', 'message' => __('tickets.toast.created', ['key' => $item->key()]), ...($stay ? ['link' => ['url' => $url, 'label' => __('tickets.toast.open')]] : [])]);

        return $stay ? back() : redirect($url);
    }

    /** Sửa một hoặc nhiều trường; chỉ gửi trường cần sửa. Người chỉ được đổi trạng thái thì gửi mỗi status. */
    public function update(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        $types = TicketTypes::for($project);
        // ô chữ dài: người khác hay AI vừa sửa thì không ghi đè, ticket không có phiên bản để lấy lại
        $item->loadMissing('bug');
        EditGuard::merge($request, array_intersect_key(self::values($item), $request->all()), $item->key(), $item->updated_by);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:500'],
            // Task và loại tự thêm đổi qua lại được; loại khác có quyền, phân cấp riêng nên không đổi
            'type' => ['sometimes', 'required', 'string', Rule::in($item->type === WorkItemType::Task ? [WorkItemType::Task->value, ...$types->keys()] : [$item->type->value])],
            ...$this->rules(),
        ]);

        if (isset($data['type'])) {
            $data['custom_type'] = $types->get($data['type'])?->key;
            unset($data['type']);
        }

        // kết luận xử lý đi cùng quyền đổi trạng thái (docs/PLAN.md mục 9.1)
        abort_unless(array_diff(array_keys($data), ['status', 'resolution', 'mentions']) === [] || $access->edit($item), 403);
        abort_unless(! isset($data['status']) || $access->transition($item, $data['status']), 403);
        abort_unless(! array_key_exists('resolution', $data) || $access->transition($item), 403);
        TicketText::check($request, array_intersect_key($data, self::TEXTS));

        $this->tickets->update($item, $request->user(), $data, $this->mentions($request));

        return back();
    }

    /** @return array<string, mixed> các ô của hai form sửa (nội dung ticket, thông tin bug), giá trị đang lưu */
    private static function values(WorkItem $item): array
    {
        $bug = $item->type === WorkItemType::Bug ? $item->bug : null;

        return [
            ...$item->only(['title', 'description']), ...($bug?->only(['steps', 'expected', 'actual', 'environment', 'build']) ?? array_fill_keys(['steps', 'expected', 'actual', 'environment', 'build'], null)),
            'platform' => $bug?->platform?->value, 'found_on' => $bug?->found_on?->format('Y-m-d'),
        ];
    }

    /** Kéo thả trên Kanban hoặc backlog. above, below: id hai ticket nằm sát nó sau khi thả. */
    public function move(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        $inProject = Rule::exists('work_items', 'id')->where('project_id', $project->id);
        $data = $request->validate([
            // bỏ trống là chỉ đổi thứ tự: trang đang mở có thể còn trạng thái cũ, không được ghi đè lên cột người khác vừa chuyển
            'status' => ['nullable', 'string', Rule::in(Statuses::for($project)->keys())],
            'above' => ['nullable', 'integer', $inProject],
            'below' => ['nullable', 'integer', $inProject],
        ]);
        $status = $data['status'] ?? null;
        abort_unless($access->transition($item, $status), 403);

        $this->tickets->move($item, $request->user(), $status, isset($data['above']) ? (int) $data['above'] : null, isset($data['below']) ? (int) $data['below'] : null);

        return back();
    }

    /** Số ticket tối đa mỗi lượt sửa hàng loạt */
    public const BULK_MAX = TestCaseController::BULK_MAX;

    /**
     * Sửa hàng loạt ticket đã tích ở trang Danh sách (đợt 4): trạng thái, người phụ trách, priority, mốc, nhãn, theo dõi, xoá.
     * Quyền xét từng ticket theo loại (WorkItemAccess): ticket không đủ quyền bị bỏ qua và được báo lại.
     */
    public function bulk(Request $request, Project $project): RedirectResponse
    {
        $access = $this->access($request, $project);
        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX],
            'keys.*' => ['integer'],
            'action' => ['required', Rule::in(['status', 'assignee', 'priority', 'milestone', 'add_label', 'remove_label', 'watch', 'unwatch', 'delete'])],
        ]);
        $action = $data['action'];
        $value = $request->validate(['value' => match ($action) {
            'status' => ['required', 'string', Rule::in(Statuses::for($project)->keys())],
            'assignee' => ['nullable', 'integer'],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'milestone' => ['nullable', 'integer'],
            'add_label', 'remove_label' => ['required', 'integer', Rule::exists('labels', 'id')->where('project_id', $project->id)],
            default => ['nullable'],
        }])['value'] ?? null;
        $items = WorkItem::query()->where('project_id', $project->id)->whereIn('number', array_unique($data['keys']))->with('labels')->get();
        [$changed, $skipped] = [0, []];

        DB::transaction(function () use ($items, $action, $value, $access, $request, &$changed, &$skipped): void {
            foreach ($items as $item) {
                $allowed = match ($action) {
                    'status' => $access->transition($item, (string) $value),
                    'delete' => $access->delete($item),
                    'watch', 'unwatch' => true,   // ai xem được ticket cũng theo dõi được
                    default => $access->edit($item),
                };

                if (! $allowed) {
                    $skipped[] = $item->key();

                    continue;
                }

                if ($action === 'delete') {
                    $item->trashWithSubtasks($request->user());
                    $changed++;

                    continue;
                }

                if ($action === 'watch' || $action === 'unwatch') {
                    $action === 'watch' ? $this->tickets->watch($item, [$request->user()->id]) : $item->watchers()->detach($request->user()->id);
                    $changed++;

                    continue;
                }

                $labels = $item->labels->pluck('id')->map(fn ($id): int => (int) $id)->all();
                $change = match ($action) {
                    'status' => ['status' => (string) $value],
                    'assignee' => ['assignee_id' => $value === null ? null : (int) $value],
                    'priority' => ['priority' => $value],
                    'milestone' => ['milestone_id' => $value === null ? null : (int) $value],
                    'add_label' => ['labels' => array_values(array_unique([...$labels, (int) $value]))],
                    default => ['labels' => array_values(array_diff($labels, [(int) $value]))],
                };
                $changed += $this->tickets->update($item, $request->user(), $change) === [] ? 0 : 1;
            }
        });

        $message = __($action === 'delete' ? 'assets.bulk.trashed' : 'tickets.bulk.done', ['count' => $changed]);
        $message .= $skipped === [] ? '' : ' '.__('tickets.bulk.skipped', ['count' => count($skipped), 'keys' => implode(', ', array_slice($skipped, 0, 5))]);
        Inertia::flash('toast', ['type' => $skipped === [] ? 'success' : 'warning', 'message' => $message]);

        return back();
    }

    public function destroy(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        abort_unless($access->delete($item), 403);

        $item->trashWithSubtasks($request->user());
        Undo::flash(__('tickets.toast.deleted', ['key' => $item->key()]), $project, 'work_item', $item->id);

        // xoá từ menu của thẻ: ở lại đúng màn đang xem
        return $request->boolean('stay') ? back() : redirect("/projects/{$project->code}/tickets");
    }

    public function watch(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->access($request, $project);
        $item = $this->find($project, $number);
        $request->validate(['watch' => ['required', 'boolean']]);
        $request->boolean('watch') ? $this->tickets->watch($item, [$request->user()->id]) : $item->watchers()->detach($request->user()->id);

        return back();
    }

    /** Xác nhận bug do AI mở đúng là lỗi */
    public function confirm(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        abort_unless($item->type === WorkItemType::Bug && $access->edit($item), 403);
        $this->tickets->confirmBug($item, $request->user());

        return back();
    }

    /** Bug không phải lỗi: đóng kèm lý do. Cùng quyền với đóng bug. */
    public function reject(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        abort_unless($item->type === WorkItemType::Bug && $access->transition($item, $item->statuses()->closed()), 403);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:5000']])['reason'];
        TicketText::check($request, ['reason' => $reason]);
        $this->tickets->rejectBug($item, $request->user(), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('bugs.rejected', ['key' => $item->key()])]);

        return back();
    }

    public function retest(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        abort_unless($item->type === WorkItemType::Bug && $access->has('bug.close'), 403);
        $data = $request->validate([
            'result' => ['required', Rule::enum(RetestResult::class)],
            'build' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:20000'],
            'test_result_id' => ['nullable', 'integer'],
        ]);
        TicketText::check($request, ['note' => $data['note'] ?? null, 'build' => $data['build'] ?? null]);
        $this->tickets->retest($item, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('tickets.toast.retested', ['key' => $item->key()])]);

        return back();
    }

    public function link(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        abort_unless($access->edit($item), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in([...WorkItemLink::TYPES, 'blocked_by', 'duplicated_by'])],
            'target' => ['required', 'integer'],
        ]);
        $target = WorkItem::query()->where('project_id', $project->id)->findOrFail((int) $data['target']);
        $forward = in_array($data['type'], WorkItemLink::TYPES, true);

        $forward ? $this->tickets->link($item, $target, $data['type'], $request->user())
            : $this->tickets->link($target, $item, $data['type'] === 'blocked_by' ? 'blocks' : 'duplicates', $request->user());

        return back();
    }

    public function unlink(Request $request, Project $project, int $number, WorkItemLink $link): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        abort_if($link->source_id !== $item->id && $link->target_id !== $item->id, 404);
        abort_unless($access->edit($item), 403);
        $this->tickets->unlink($link, $request->user());

        return back();
    }

    /** Gắn, gỡ test case chưa có requirement */
    public function testCase(Request $request, Project $project, int $number): RedirectResponse
    {
        $access = $this->access($request, $project);
        $item = $this->find($project, $number);
        abort_unless($access->has('test_case.edit') && $item->type !== WorkItemType::Epic, 403);
        $data = $request->validate(['test_case' => ['required', 'integer'], 'attach' => ['required', 'boolean']]);
        $case = TestCase::query()->where('project_id', $project->id)->findOrFail((int) $data['test_case']);
        $this->tickets->testCase($item, $case, $request->boolean('attach'), $request->user());

        return back();
    }

    /** Ô tìm để gắn: ticket, requirement, test case. Trả tối đa 20 mục. */
    public function candidates(Request $request, Project $project): JsonResponse
    {
        $access = $this->access($request, $project);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['ticket', 'parent', 'requirement', 'test_case'])],
            'q' => ['nullable', 'string', 'max:100'],
            // id đã gắn rồi, cách nhau bằng dấu phẩy: bỏ ở đây, không thì 20 mục đầu đã gắn hết là danh sách trống
            'exclude' => ['nullable', 'string', 'max:20000', 'regex:/^[\d,]*$/'],
        ]);
        $exclude = array_flip(explode(',', $data['exclude'] ?? ''));
        [$query, $column, $title] = match ($data['kind']) {
            'requirement' => [Requirement::query()->toBase(), 'req_id', 'title'],
            'test_case' => [TestCase::query()->where('is_deprecated', false)->toBase(), 'tc_id', 'scenario'],
            'parent' => [WorkItem::query()->whereIn('type', WorkItemType::Subtask->parents())->toBase(), 'number', 'title'],
            default => [WorkItem::query()->toBase(), 'number', 'title'],
        };
        abort_unless($access->has(['requirement' => 'requirement.view', 'test_case' => 'test_case.view'][$data['kind']] ?? 'project.view'), 403);

        $words = Search::words($data['q'] ?? '');
        $found = [];
        $column === 'number' ? $query->orderByDesc('number') : $query->orderByRaw("length({$column})")->orderBy($column);

        foreach ($query->where('project_id', $project->id)->select(['id', "{$column} as item_key", "{$title} as item_title"])->cursor() as $row) {
            $key = $column === 'number' ? "{$project->code}-{$row->item_key}" : (string) $row->item_key;

            if (! isset($exclude[(string) $row->id]) && Search::matches($words, $key, $row->item_title)) {
                $found[] = ['id' => (int) $row->id, 'key' => $key, 'title' => mb_substr((string) $row->item_title, 0, 300)];
            }

            if (count($found) === 20) {
                break;
            }
        }

        // requirement chỉ thuộc một Story: chọn mục đang ở Story khác là chuyển nó đi, nên nói rõ trước khi chọn
        if ($data['kind'] === 'requirement') {
            $owned = Requirement::query()->whereKey(array_column($found, 'id'))->with('story:id,number,external_code')->get(['id', 'story_id'])->keyBy('id');
            $found = array_map(function (array $f) use ($owned, $project): array {
                $story = $owned->get($f['id'])?->story;

                return [...$f, 'note' => $story === null ? null : __('tickets.in_story', ['key' => $story->external_code ?? "{$project->code}-{$story->number}"])];
            }, $found);
        }

        return response()->json(['data' => $found]);
    }

    private function access(Request $request, Project $project): WorkItemAccess
    {
        $this->authorize('view', $project);

        return new WorkItemAccess($request->user(), $project);
    }

    private function find(Project $project, int $number): WorkItem
    {
        return WorkItem::query()->where('project_id', $project->id)->where('number', $number)->firstOrFail()->setRelation('project', $project);
    }

    /** @return array{0: WorkItemAccess, 1: array<string, string>} */
    private function open(Request $request, Project $project): array
    {
        $access = $this->access($request, $project);
        $data = $request->validate([...WorkItemQuery::rules($project), 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $keys = array_keys(WorkItemQuery::rules($project));

        return [$access, array_map(fn (string $key) => (string) ($data[$key] ?? ''), array_combine($keys, $keys))];
    }

    /**
     * Epic không phải việc để kéo: Kanban, backlog chỉ hiện Epic khi đang tìm chữ hoặc lọc đúng loại Epic.
     *
     * @param  array<string, string>  $filters
     * @return Builder<WorkItem>
     */
    private function visible(WorkItemAccess $access, array $filters): Builder
    {
        return WorkItemQuery::filtered($access->project, $access->user, [...$filters, 'status' => ''])
            ->when($filters['type'].$filters['q'] === '', fn ($q) => $q->where('type', '!=', WorkItemType::Epic));
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function shared(WorkItemAccess $access, array $filters): array
    {
        $project = $access->project;

        return [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($access->user, $project),
            'filters' => $filters,
            'savedFilters' => fn () => SavedFilter::query()->where(['project_id' => $project->id, 'user_id' => $access->user->id])->orderBy('name')->get(['id', 'name', 'filters']),
            // count: tính cả thùng rác, để biết xoá cột có phải chuyển ticket đi không
            'statuses' => function () use ($project): array {
                $counts = DB::table('work_items')->where('project_id', $project->id)->groupBy('status')->pluck(DB::raw('count(*)'), 'status');

                return Statuses::for($project)->all->map(fn (TicketStatus $s) => [...$s->present(), 'count' => (int) ($counts[$s->key] ?? 0)])->values()->all();
            },
            // loại dự án tự thêm; count tính cả thùng rác
            'ticketTypes' => function () use ($project): array {
                $counts = DB::table('work_items')->where('project_id', $project->id)->whereNotNull('custom_type')->groupBy('custom_type')->pluck(DB::raw('count(*)'), 'custom_type');

                return TicketTypes::for($project)->all->map(fn (TicketType $t) => [...$t->present(), 'count' => (int) ($counts[$t->key] ?? 0)])->values()->all();
            },
            'creatable' => fn () => $access->creatable(),
            'closeBug' => fn () => $access->has('bug.close'),
            'members' => fn () => Mentions::options($project),
            'labels' => fn () => Label::query()->where('project_id', $project->id)->withCount('workItems')->orderBy('name')->get()
                ->map(fn (Label $l) => ['id' => $l->id, 'name' => $l->name, 'color' => $l->color, 'count' => $l->work_items_count]),
            'epics' => fn () => $this->epics($project),
            'milestones' => fn () => Milestone::query()->where('project_id', $project->id)->orderByRaw("case when status = 'done' then 1 else 0 end")->orderByDesc('id')->get()
                ->map(fn (Milestone $m) => ['id' => $m->id, 'slug' => $m->slug, 'name' => $m->name, 'done' => $m->status === 'done']),
            // bộ lọc bug theo test case, requirement: chỉ liệt kê mã đang có bug
            'bugSources' => function () use ($project, $access): array {
                if (! $access->has('test_case.view')) {
                    return ['test_cases' => [], 'requirements' => []];
                }

                $cases = TestCase::query()->where('project_id', $project->id)->whereIn('id', BugDetail::query()->whereIn('work_item_id', WorkItem::query()->where('project_id', $project->id)->select('id'))
                    ->whereNotNull('test_case_id')->select('test_case_id'))->with('requirements:id,req_id')->orderByRaw('length(tc_id)')->orderBy('tc_id')->get(['id', 'tc_id']);

                return ['test_cases' => $cases->pluck('tc_id')->all(), 'requirements' => ! $access->has('requirement.view') ? [] : $cases->flatMap(fn (TestCase $c) => $c->requirements->pluck('req_id'))->unique()->sort(SORT_NATURAL)->values()->all()];
            },
            'modules' => function () use ($project) {
                $defaults = new BugDefaults($project);

                return $project->modules()->get()->map(fn (Module $m) => ['id' => $m->id, 'prefix' => $m->prefix, 'name' => $m->name, 'bug_assignee_id' => $defaults->assignee($m->id)]);
            },
            'bugPriority' => $project->bug_priority,
        ];
    }

    /** @return array<int, array<string, mixed>> issue tương ứng ở Jira, GitLab, GitHub */
    private function issues(WorkItem $item): array
    {
        return $item->issueLinks()->with('tracker')->get()->map(fn (IssueLink $l): array => [
            ...$l->only(['id', 'url', 'origin', 'error']), 'provider' => $l->tracker->provider, 'key' => $l->external_key, 'status' => $l->remote_status, 'group' => $l->remote_group,
            'active' => $l->tracker->is_active, 'synced_at' => $l->synced_at?->toIso8601String(),
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function epics(Project $project): array
    {
        return WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Epic)->orderBy('number')->get(['id', 'number', 'title'])
            ->map(fn (WorkItem $e) => ['id' => $e->id, 'number' => $e->number, 'key' => "{$project->code}-{$e->number}", 'title' => $e->title])->all();
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return list<array<string, mixed>>
     */
    private function cards(Builder $query, WorkItemAccess $access): array
    {
        // mô tả có thể rất dài, thẻ không cần
        $items = $query->select(array_map(fn (string $c): string => "work_items.{$c}", ['id', 'project_id', 'number', 'type', 'custom_type', 'title', 'status', 'priority', 'parent_id', 'assignee_id', 'due_date', 'created_by', 'source']))
            ->with(['parent.parent', 'assignee', 'labels', 'bug'])->get();
        $ids = $items->modelKeys();
        // đếm gộp cho các thẻ vừa lấy: đếm bằng câu con thì CSDL chạy lại cho từng ticket của cột, dự án vài nghìn ticket mất nửa giây
        $comments = DB::table('work_item_comments')->whereIn('work_item_id', $ids)->whereNull('deleted_at')->groupBy('work_item_id')->pluck(DB::raw('count(*)'), 'work_item_id');
        $subtasks = DB::table('work_items')->whereIn('parent_id', $ids)->where('type', WorkItemType::Subtask->value)->whereNull('deleted_at')
            ->groupBy('parent_id', 'status')->get(['parent_id', 'status', DB::raw('count(*) as total')])->groupBy('parent_id');
        $watching = array_flip(DB::table('work_item_watchers')->whereIn('work_item_id', $ids)->where('user_id', $access->user->id)->pluck('work_item_id')->all());
        $closed = Statuses::for($access->project)->closedKeys();

        foreach ($items as $item) {
            $own = $subtasks->get($item->id, collect());
            $item->setAttribute('comments_count', (int) ($comments[$item->id] ?? 0))->setAttribute('watching', isset($watching[$item->id]))
                ->setAttribute('subtasks_count', (int) $own->sum('total'))->setAttribute('subtasks_done', (int) $own->whereIn('status', $closed)->sum('total'));
        }

        return array_values($items->map(fn (WorkItem $i) => $this->card($i, $access))->all());
    }

    /** @return array<string, mixed> */
    private function card(WorkItem $item, WorkItemAccess $access): array
    {
        $code = $access->project->code;
        $parent = $item->parent_id === null ? null : $item->parent;

        return [
            'id' => $item->id,
            'number' => $item->number,
            'key' => "{$code}-{$item->number}",
            'type' => $item->typeKey(),
            'title' => $item->title,
            'status' => $item->status,
            'priority' => $item->priority?->value,
            'due_date' => $item->due_date?->format('Y-m-d'),
            'assignee' => $this->person($item->assignee),
            'parent' => $parent === null ? null : ['id' => $parent->id, 'number' => $parent->number, 'key' => "{$code}-{$parent->number}", 'title' => $parent->title, 'type' => $parent->typeKey()],
            // Epic của thẻ: cha trực tiếp, hay cha của ticket cha (Subtask)
            'epic' => $parent === null ? null : ($parent->type === WorkItemType::Epic ? $parent->id : $parent->parent?->id), // Epic ở thùng rác: coi như không có
            'labels' => $item->relationLoaded('labels') ? $item->labels->map(fn (Label $l) => ['id' => $l->id, 'name' => $l->name, 'color' => $l->color])->all() : [],
            'comments' => (int) $item->getAttribute('comments_count'),
            'subtasks' => [(int) $item->getAttribute('subtasks_done'), (int) $item->getAttribute('subtasks_count')],
            'can_move' => $access->transition($item),
            'watching' => (bool) ($item->getAttributes()['watching'] ?? false),
            'can' => ['edit' => $access->edit($item), 'delete' => $access->delete($item), 'watch' => $access->participates()],
            'severity' => $item->type === WorkItemType::Bug ? $item->bug?->severity?->value : null,
            'unconfirmed' => $item->type === WorkItemType::Bug && $item->source === 'ai' && $item->bug?->confirmed_at === null && $item->bug?->resolution === null && ! $item->isClosed(),
        ];
    }

    /**
     * Phần riêng của bug: mức ảnh hưởng, môi trường, tái hiện, nơi phát hiện, evidence gốc, lịch sử retest.
     *
     * @return array<string, mixed>
     */
    private function bug(WorkItem $item, WorkItemAccess $access): array
    {
        $bug = $item->bug?->load(['testCase', 'run', 'testResult.attachments', 'confirmer']);
        $project = $access->project;
        $sees = $access->has('test_case.view');
        $values = array_intersect_key($this->tickets->snapshot($item), array_flip(WorkItemService::BUG_FIELDS));
        $case = $bug?->testCase;
        $run = $bug?->run;

        return [
            ...array_diff_key($values, ['test_case_id' => 1, 'test_result_id' => 1]),
            'test_case' => ! $sees || $case === null ? null : ['id' => $case->id, 'key' => $case->tc_id, 'title' => $case->scenario, 'requirements' => $case->req_ids ?? []],
            'run' => ! $sees || $run === null ? null : ['number' => $run->number, 'key' => "{$project->code}-R{$run->number}", 'name' => $run->name],
            'evidence' => $sees && $bug?->testResult !== null ? $bug->testResult->attachments->map(fn (Attachment $a) => $a->present($project, $access->user, false))->all() : [],
            'confirmed_by' => $bug?->confirmer?->name,
            'confirmed_at' => $bug?->confirmed_at?->toIso8601String(),
            'can_retest' => $access->has('bug.close'),
            'can_reject' => $access->transition($item, $item->statuses()->closed()),
            'can_resolve' => $access->transition($item),
            'retests' => $item->retests()->with(['user', 'testResult.run'])->get()->map(fn (BugRetest $r) => [
                'id' => $r->id, 'result' => $r->result->value, 'build' => $r->build, 'note' => $r->note, 'date' => $r->retested_on->format('Y-m-d'),
                'by' => $r->user?->name, 'agent' => $r->agent,
                // lần chạy đang ở thùng rác thì quan hệ này là null
                'run' => $sees && $r->testResult?->run !== null ? ['number' => $r->testResult->run->number, 'key' => "{$project->code}-R{$r->testResult->run->number}"] : null,
            ])->all(),
        ];
    }

    /** @return array{id: int, name: string, avatar: string|null}|null */
    private function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'name' => $user->name, 'avatar' => $user->avatar];
    }

    /** @return list<array<string, mixed>> */
    private function links(WorkItem $item): array
    {
        $links = WorkItemLink::query()->with(['source', 'target'])
            ->where(fn ($q) => $q->where('source_id', $item->id)->orWhere('target_id', $item->id))->orderBy('id')->get();
        $code = $item->project->code;

        // ticket bên kia đang ở thùng rác thì ẩn đi, phục hồi là hiện lại
        return array_values($links->filter(fn (WorkItemLink $l) => $l->getRelation('source') !== null && $l->getRelation('target') !== null)
            ->map(function (WorkItemLink $l) use ($item, $code): array {
                $forward = $l->source_id === $item->id;
                $other = $forward ? $l->target : $l->source;

                return [
                    'id' => $l->id, 'type' => $forward ? $l->type : WorkItemService::inverse($l->type),
                    'key' => "{$code}-{$other->number}", 'number' => $other->number, 'title' => $other->title,
                    'ticket_type' => $other->typeKey(), 'status' => $other->status,
                ];
            })->all());
    }

    /** Số luồng comment (comment cha kèm trả lời) hiện sẵn; nhiều hơn thì có nút Xem thêm */
    public const COMMENT_THREADS = 10;

    /** @return array{items: list<array<string, mixed>>, total: int, hidden: int} */
    private function comments(WorkItem $item, WorkItemAccess $access, bool $all): array
    {
        $viewer = $access->user;
        $rows = $item->comments()->with(['user', 'attachments'])->orderBy('id')->get();
        // comment cha đã xoá: các trả lời đứng thành luồng riêng; trả lời viết lúc đó trỏ vào một trả lời khác, nên lần lên tới gốc
        $ids = $rows->pluck('id')->all();
        $parents = $rows->pluck('parent_id', 'id')->all();
        $root = function (WorkItemComment $c) use ($parents): int {
            $id = $c->id;

            while (($up = $parents[$id] ?? null) !== null && array_key_exists($up, $parents)) {
                $id = $up;
            }

            return $id;
        };
        $threads = $rows->map($root)->unique()->values();
        $shown = $all ? $threads : $threads->slice(-self::COMMENT_THREADS)->values();
        $rows = $rows->filter(fn (WorkItemComment $c) => $shown->contains($root($c)));

        $items = array_values($rows->map(function (WorkItemComment $c) use ($access, $viewer, $root): array {
            // ảnh dán trong nội dung hiện ngay chỗ đó, không lặp lại ở danh sách đính kèm
            [$body, $inline] = InlineImages::render($c->body, $c->attachments, $access->project);

            return [
                'id' => $c->id, 'body' => $body, 'author' => $this->person($c->user), 'agent' => $c->agent, 'source' => $c->source,
                'created_at' => $c->created_at?->toIso8601String(), 'edited_at' => $c->edited_at?->toIso8601String(),
                'can_edit' => $c->user_id === $viewer->id && $access->comment(),
                'can_delete' => ($c->user_id === $viewer->id && $access->comment()) || $access->has('comment.moderate'),
                'attachments' => $c->attachments->reject(fn (Attachment $a) => in_array($a->id, $inline, true))
                    ->map(fn (Attachment $a) => $a->present($access->project, $viewer, false))->values()->all(),
                'parent_id' => $root($c) === $c->id ? null : $root($c),
            ];
        })->all());

        return ['items' => $items, 'total' => count($ids), 'hidden' => $threads->count() - $shown->count()];
    }

    /**
     * Requirement, test case, độ phủ của Story (docs/PLAN.md mục 4.1). Epic, Subtask không có phần này.
     *
     * @return array<string, mixed>|null
     */
    private function testing(WorkItem $item, WorkItemAccess $access): ?array
    {
        if (in_array($item->type, [WorkItemType::Epic, WorkItemType::Subtask], true)) {
            return null;
        }

        $seesCases = $access->has('test_case.view');
        $requirements = $item->type === WorkItemType::Story && $access->has('requirement.view')
            ? $item->requirements()->withCount(['testCases' => RequirementQuery::inUse(...)])->orderByRaw('length(req_id)')->orderBy('req_id')->get() : null;
        // kết quả chạy gần nhất của mọi test case thuộc Story: qua requirement và gắn thẳng
        $viaRequirements = $requirements === null || ! $seesCases ? collect() : DB::table('requirement_test_case')
            ->whereIn('requirement_id', $requirements->modelKeys())->whereIn('test_case_id', TestCase::query()->where('is_deprecated', false)->select('id'))->get();
        $direct = $seesCases ? $item->testCases()->pluck('is_deprecated', 'test_cases.id') : collect();
        $caseIds = $viaRequirements->pluck('test_case_id')->merge($direct->keys())->map(fn ($id): int => (int) $id)->unique()->values();
        $latest = $caseIds->isEmpty() ? collect() : LatestResults::for($access->project, array_values($caseIds->all()));
        $counted = $caseIds->reject(fn (int $id) => (bool) $direct->get($id)); // gắn thẳng mà đã Deprecated: vẫn hiện trong danh sách, không tính vào số
        $count = fn (Collection $ids): array => [...array_fill_keys(['pass', 'fail', 'blocked', 'skipped'], 0),
            ...$ids->map(fn ($id) => $latest->get((int) $id)?->result)->filter()->countBy()->all(), 'total' => $ids->count()];

        return [
            'results' => $counted->isEmpty() ? null : $count($counted),
            'requirements' => $requirements?->map(fn (Requirement $r) => [
                'id' => $r->id, 'key' => $r->req_id, 'title' => $r->title, 'status' => $r->status->value, 'test_cases' => $r->test_cases_count,
                'results' => $count($viaRequirements->where('requirement_id', $r->id)->pluck('test_case_id')),
            ])->all(),
            'test_cases' => $seesCases
                ? $item->testCases()->orderByRaw('length(tc_id)')->orderBy('tc_id')->get(['test_cases.id', 'tc_id', 'scenario', 'priority', 'platform', 'is_deprecated'])
                    ->map(fn (TestCase $t) => ['id' => $t->id, 'key' => $t->tc_id, 'title' => $t->scenario, 'priority' => $t->priority?->value, 'platform' => $t->platform->value, 'deprecated' => $t->is_deprecated, 'last' => $latest->get($t->id)?->result])->all()
                : null,
        ];
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'description' => ['sometimes', 'nullable', 'string', 'max:50000'],
            'status' => ['sometimes', 'required', 'string', 'max:20'],   // khoá của dự án; WorkItemService kiểm
            'priority' => ['sometimes', 'nullable', Rule::enum(Priority::class)],
            'parent_id' => ['sometimes', 'nullable', 'integer'],
            'module_id' => ['sometimes', 'nullable', 'integer'],
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'milestone_id' => ['sometimes', 'nullable', 'integer'],
            'labels' => ['sometimes', 'array', 'max:20'],
            'labels.*' => ['integer'],
            'severity' => ['sometimes', 'nullable', Rule::enum(Severity::class)],
            'resolution' => ['sometimes', 'nullable', Rule::enum(Resolution::class)],
            'platform' => ['sometimes', 'nullable', Rule::enum(Platform::class)],
            'environment' => ['sometimes', 'nullable', 'string', 'max:500'],
            'build' => ['sometimes', 'nullable', 'string', 'max:255'],
            'steps' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'expected' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'actual' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'found_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'test_case_id' => ['sometimes', 'nullable', 'integer'],
            'test_result_id' => ['sometimes', 'nullable', 'integer'],
            'mentions' => ['sometimes', 'array', 'max:50'],
            'mentions.*' => ['integer'],
        ];
    }

    /** @return list<int> */
    private function mentions(Request $request): array
    {
        return array_values(array_map(intval(...), (array) $request->input('mentions', [])));
    }
}
