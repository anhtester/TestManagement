<?php

namespace App\Http\Controllers\Projects;

use App\Changes\ChangeService;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestCase;
use App\Models\ChangeRequestRequirement;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\WorkItem;
use App\Support\EditGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Change request (docs/PLAN.md mục 4, hạng mục 2): ticket đổi requirement nào, test case nào phải xem lại, đã xử lý tới đâu. */
class ChangeRequestController extends PlanController
{
    public function __construct(private ChangeService $service) {}

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRequirements', $project);
        $changes = ChangeRequest::query()->where('project_id', $project->id)->with(['module', 'requirements'])
            ->withCount(['cases', 'cases as open_count' => fn ($q) => $q->where('status', 'open')])
            ->orderByRaw('changed_on is null')->orderByDesc('changed_on')->orderByDesc('id')->limit(500)->get();

        return Inertia::render('projects/change-requests/index', [
            ...$this->shared($request, $project), 'edit' => $request->user()->can('editRequirements', $project),
            'changes' => $changes->map(fn (ChangeRequest $c) => [
                ...$this->props($c), 'cases' => (int) $c->getAttribute('cases_count'), 'open' => (int) $c->getAttribute('open_count'),
                'kinds' => $c->requirements->countBy('kind'),
            ]),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        $this->authorize('editRequirements', $project);

        return $this->form($request, $project, null);
    }

    public function edit(Request $request, Project $project, int $change): Response
    {
        $this->authorize('editRequirements', $project);

        return $this->form($request, $project, $this->find($project, $change));
    }

    /** Xem trước test case bị ảnh hưởng trong lúc chọn requirement */
    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorize('editRequirements', $project);
        $data = $request->validate(['requirements' => ['present', 'array', 'max:500'], 'requirements.*' => [Rule::in(ChangeRequestRequirement::KINDS)]]);

        return response()->json(['data' => $this->service->impact($project, $data['requirements'])]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('editRequirements', $project);

        return $this->save($request, $project, new ChangeRequest(['project_id' => $project->id]));
    }

    public function update(Request $request, Project $project, int $change): RedirectResponse
    {
        $this->authorize('editRequirements', $project);

        return DB::transaction(function () use ($request, $project, $change): RedirectResponse {
            $c = ChangeRequest::query()->where('project_id', $project->id)->lockForUpdate()->findOrFail($change);
            EditGuard::merge($request, self::values($project, $c), $c->code, $c->updated_by);

            return $this->save($request, $project, $c);
        });
    }

    public function show(Request $request, Project $project, int $change): Response
    {
        $this->authorize('viewRequirements', $project);
        $c = $this->find($project, $change)->load(['module', 'ticket', 'creator', 'requirements', 'cases.resolver']);
        $known = Requirement::query()->where('project_id', $project->id)->whereIn('req_id', $c->requirements->pluck('req_key'))->withCount(['testCases' => fn ($q) => $q->where('is_deprecated', false)])->get()->keyBy('req_id');
        $cases = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', $c->cases->pluck('tc_key')->filter())->get()->keyBy('tc_id');

        return Inertia::render('projects/change-requests/show', [
            ...$this->shared($request, $project),
            'edit' => $request->user()->can('editRequirements', $project), 'resolve' => $request->user()->can('reviewTestCases', $project),
            'change' => [
                ...$this->props($c), 'description' => $c->description, 'creator' => $c->creator?->name, 'source_file' => $c->source_file,
                'ticket' => $c->ticket === null ? null : ['number' => $c->ticket->number, 'key' => "{$project->code}-{$c->ticket->number}", 'title' => $c->ticket->title],
            ],
            'requirements' => $c->requirements->map(fn (ChangeRequestRequirement $r) => [
                'key' => $r->req_key, 'kind' => $r->kind, 'known' => $known->has($r->req_key), 'title' => $known->get($r->req_key)?->title,
                'covered' => (int) $known->get($r->req_key)?->getAttribute('test_cases_count') > 0,
            ]),
            'cases' => $c->cases->map(function (ChangeRequestCase $i) use ($cases, $known): array {
                $case = $i->tc_key === null ? null : $cases->get($i->tc_key);
                $wanted = preg_match_all('/REQ(?:-[A-Z0-9]+)+-\d+/', (string) $i->requirements, $m) ? $m[0] : [];

                return [
                    ...$i->only(['id', 'action', 'requirements', 'reason', 'status', 'note']), 'key' => $i->tc_key, 'known' => $case !== null, 'title' => $case?->scenario,
                    'platform' => $case?->platform->value, 'deprecated' => $case !== null && $case->is_deprecated,
                    // việc có vẻ đã làm xong: test case có bản mới, đã Deprecated, hoặc requirement mới đã có test case
                    'updated' => match (true) {
                        $i->action === 'create' => $wanted !== [] && collect($wanted)->every(fn (string $id) => (int) $known->get($id)?->getAttribute('test_cases_count') > 0),
                        $case === null => false,
                        $i->action === 'deprecate' => $case->is_deprecated,
                        default => $i->case_version !== null && $case->version > $i->case_version,
                    },
                    'resolved_by' => $i->resolver?->name, 'resolved_at' => $i->resolved_at?->toIso8601String(),
                ];
            }),
        ]);
    }

    /** Đánh dấu đã xử lý, bỏ qua, hoặc mở lại */
    public function resolve(Request $request, Project $project, int $change): RedirectResponse
    {
        $this->authorize('reviewTestCases', $project);
        $data = $request->validate([
            'items' => ['required', 'array', 'max:2000'], 'items.*' => ['integer'], 'status' => ['required', Rule::in(ChangeRequestCase::STATUSES)], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->checkText($request, ['note' => $data['note'] ?? null]);
        $this->service->resolve($this->find($project, $change), $request->user(), array_values(array_map(intval(...), $data['items'])), $data['status'], $data['note'] ?? null);

        return back();
    }

    public function destroy(Request $request, Project $project, int $change): RedirectResponse
    {
        $this->authorize('editRequirements', $project);
        $c = $this->find($project, $change);
        $c->moveToTrash($request->user());
        $this->toast('runs.toast.deleted', ['key' => $c->code]);

        return redirect("/projects/{$project->code}/requirements/change-requests");
    }

    private function save(Request $request, Project $project, ChangeRequest $change): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100', Rule::unique('change_requests', 'code')->where('project_id', $project->id)
                ->where(fn ($q) => $q->where('module_id', $request->input('module_id')))->ignore($change->id)],
            'title' => ['required', 'string', 'max:500'],
            'module_id' => ['nullable', 'integer', Rule::exists('modules', 'id')->where('project_id', $project->id)->whereNull('deleted_at')],
            'ticket' => ['nullable', 'string', 'max:30'],
            'changed_on' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:20000'],
            'requirements' => ['required', 'array', 'min:1', 'max:500'], 'requirements.*' => [Rule::in(ChangeRequestRequirement::KINDS)],
        ], [], ['code' => __('changes.code')]);
        $this->checkText($request, array_intersect_key($data, array_flip(['title', 'description'])));
        $ticket = null;

        if (($data['ticket'] ?? '') !== '') {
            $number = preg_match('/^(?:'.preg_quote($project->code, '/').'-)?(\d{1,9})$/i', trim((string) $data['ticket']), $m) ? (int) $m[1] : 0;
            $ticket = WorkItem::query()->where('project_id', $project->id)->where('number', $number)->first()
                ?? throw ValidationException::withMessages(['ticket' => __('changes.error.ticket', ['code' => $project->code])]);
        }

        // requirement đã gắn từ trước thì giữ, kể cả khi nay nằm trong thùng rác: chỉ kiểm mã mới thêm
        $unknown = array_diff(array_keys($data['requirements']), $change->requirements()->pluck('req_key')->all(), Requirement::query()->where('project_id', $project->id)->whereIn('req_id', array_keys($data['requirements']))->pluck('req_id')->all());

        if ($unknown !== []) {
            throw ValidationException::withMessages(['requirements' => __('changes.error.requirements', ['ids' => implode(', ', array_slice($unknown, 0, 10))])]);
        }

        // ticket đang ở thùng rác thì form hiện ô trống: giữ liên kết, phục hồi ticket là nối lại
        $hiddenTicket = $ticket === null && $change->ticket === null ? $change->work_item_id : null;
        $change->fill([...array_intersect_key($data, array_flip(['code', 'title', 'module_id', 'changed_on', 'description'])), 'work_item_id' => $ticket->id ?? $hiddenTicket]);
        $change->forceFill(['updated_by' => $request->user()->id, 'created_by' => $change->created_by ?? $request->user()->id])->save();
        // việc do impact report của repo skills kể ra thì giữ, chỉ thêm việc tính được từ requirement
        // requirement đang ở thùng rác thì không tính lại được: giữ việc đã có của nó
        $trashed = Requirement::onlyTrashed()->where('project_id', $project->id)->whereIn('req_id', array_keys($data['requirements']))->pluck('req_id')->all();
        $own = array_values($change->cases()->get()->filter(fn (ChangeRequestCase $c) => $change->source === 'import' || array_intersect(explode(', ', (string) $c->requirements), $trashed) !== [])->map(fn (ChangeRequestCase $c) => ['tc_key' => $c->tc_key, 'action' => $c->action, 'requirements' => $c->requirements, 'reason' => $c->reason])->all());
        $have = array_filter(array_column($own, 'tc_key'));
        $impact = array_filter($this->service->impact($project, array_diff_key($data['requirements'], array_flip($trashed))), fn (array $row) => ! in_array($row['tc_key'], $have, true) && ($row['tc_key'] !== null || $change->source !== 'import' || $own === []));
        $this->service->save($change, $data['requirements'], [...$own, ...array_values($impact)]);
        $this->toast('changes.toast.saved', ['code' => $change->code]);

        return redirect("/projects/{$project->code}/requirements/change-requests/{$change->id}");
    }

    private function form(Request $request, Project $project, ?ChangeRequest $c): Response
    {
        return Inertia::render('projects/change-requests/edit', [
            ...$this->shared($request, $project),
            'change' => $c === null ? null : [
                ...$this->props($c), ...($values = self::values($project, $c)), 'requirements' => (object) $values['requirements'],
            ],
            'seen' => $c === null ? null : EditGuard::marks(self::values($project, $c)),
            'options' => Requirement::query()->where('requirements.project_id', $project->id)->join('modules', 'modules.id', '=', 'requirements.module_id')
                ->orderBy('modules.prefix')->orderByRaw('length(req_id)')->orderBy('req_id')->toBase()->get(['req_id', 'title', 'modules.prefix', 'requirements.status'])
                ->map(fn ($r) => ['key' => $r->req_id, 'title' => $r->title, 'module' => $r->prefix, 'status' => $r->status]),
        ]);
    }

    /** @return array<string, mixed> các ô của form, giá trị đang lưu */
    private static function values(Project $project, ChangeRequest $c): array
    {
        return [
            ...$c->only(['code', 'title', 'module_id', 'description']), 'changed_on' => $c->changed_on?->format('Y-m-d'),
            'ticket' => $c->ticket === null ? '' : "{$project->code}-{$c->ticket->number}",
            'requirements' => $c->requirements()->pluck('kind', 'req_key')->all(),
        ];
    }

    private function find(Project $project, int $id): ChangeRequest
    {
        return ChangeRequest::query()->where('project_id', $project->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function props(ChangeRequest $c): array
    {
        return [
            ...$c->only(['id', 'code', 'title', 'source']), 'changed_on' => $c->changed_on?->format('Y-m-d'),
            'module' => $c->module === null ? null : ['prefix' => $c->module->prefix, 'name' => $c->module->name],
        ];
    }
}
