<?php

namespace App\Http\Controllers\Projects;

use App\Automation\AutomationStatus;
use App\Enums\Platform;
use App\Export\ReleaseReportMarkdown;
use App\Models\AutomationRun;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\WorkItem;
use App\Planning\ExitCriteria;
use App\Reports\ReleaseReport;
use App\Support\EditGuard;
use App\TestRuns\TestRunService;
use App\WorkItems\TicketTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Mốc release kèm test plan: phạm vi, tiêu chí exit chốt trước, ngoại lệ, quyết định go / no-go (docs/PLAN.md mục 4, hạng mục 5). */
class MilestoneController extends PlanController
{
    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $milestones = Milestone::query()->where('project_id', $project->id)
            ->orderByRaw("case status when 'active' then 0 when 'planned' then 1 else 2 end")->orderByRaw('due_on is null')->orderByDesc('due_on')->orderByDesc('id')->get();

        return Inertia::render('projects/plans/index', [
            ...$this->shared($request, $project),
            'milestones' => $milestones->map(function (Milestone $m) use ($project): array {
                // mốc đã xong giữ số lúc quyết định, không tính lại
                $report = $m->status === 'done' && $m->decision_snapshot !== null ? $m->decision_snapshot : self::summary(ReleaseReport::build($project, $m));

                return [...self::props($m), 'report' => $report];
            }),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        $this->authorize('managePlans', $project);

        return $this->form($request, $project, null);
    }

    public function edit(Request $request, Project $project, string $slug): Response
    {
        $this->authorize('managePlans', $project);

        return $this->form($request, $project, $this->find($project, $slug));
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('managePlans', $project);
        $milestone = new Milestone(['project_id' => $project->id]);
        $this->save($request, $project, $milestone);
        $this->toast('plans.toast.created', ['name' => $milestone->name]);

        return redirect("/projects/{$project->code}/plans/{$milestone->slug}");
    }

    public function update(Request $request, Project $project, string $slug): RedirectResponse
    {
        $this->authorize('managePlans', $project);
        $milestone = DB::transaction(function () use ($request, $project, $slug): Milestone {
            $milestone = $this->find($project, $slug, lock: true);
            EditGuard::merge($request, self::values($milestone), (string) $milestone->name, $milestone->updated_by);
            $this->save($request, $project, $milestone);

            return $milestone;
        });
        $this->toast('plans.toast.saved', ['name' => $milestone->name]);

        return redirect("/projects/{$project->code}/plans/{$milestone->slug}");
    }

    /** Báo cáo go / no-go ra file Markdown theo khung báo cáo tổng hợp của repo skills; ghi nhật ký như mọi lần xuất */
    public function export(Request $request, Project $project, string $slug): HttpResponse
    {
        $this->authorize('viewRuns', $project);
        $m = $this->find($project, $slug);
        $markdown = ReleaseReportMarkdown::render($project, $m, ReleaseReport::build($project, $m));
        activity('milestone')->causedBy($request->user())->performedOn($m)->event('exported')->withProperties(['format' => 'md'])->log('exported');

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'no-store',
            'Content-Disposition' => 'attachment; filename="test_summary_'.$m->slug.'_'.now((string) config('app.local_timezone'))->format('Ymd').'.md"',
        ]);
    }

    public function show(Request $request, Project $project, string $slug): Response
    {
        $this->authorize('viewRuns', $project);
        $m = $this->find($project, $slug)->load(['creator', 'decider']);
        $modules = $project->modules()->get()->keyBy('id');
        $runs = TestRun::query()->where('milestone_id', $m->id)->latest('id')->limit(20)->get();
        $stats = TestRunService::stats(array_values(array_map(intval(...), $runs->modelKeys())));

        return Inertia::render('projects/plans/show', [
            ...$this->shared($request, $project),
            'milestone' => [
                ...self::props($m), 'description' => $m->description, 'objectives' => $m->objectives, 'out_of_scope' => $m->out_of_scope, 'creator' => $m->creator?->name,
                'criteria_changed_at' => $m->criteria_changed_at?->toIso8601String(), 'decision_note' => $m->decision_note, 'decided_by' => $m->decider?->name,
                'decided_at' => $m->decided_at?->toIso8601String(), 'decision_snapshot' => $m->decision_snapshot,
                'scope' => array_values(array_filter(array_map(fn (array $p) => ($module = $modules->get($p['module_id'])) === null ? null
                    : ['module' => ['prefix' => $module->prefix, 'name' => $module->name], 'platform' => $p['platform']], $m->scope ?? []))),
            ],
            'report' => fn () => ReleaseReport::build($project, $m),
            'runs' => $runs->map(fn (TestRun $r) => [
                'number' => $r->number, 'key' => "{$project->code}-R{$r->number}", 'name' => $r->name, 'status' => $r->status, 'platform' => $r->platform->value,
                'date' => ($r->started_at ?? $r->created_at)?->toIso8601String(), 'stats' => $stats[$r->id],
            ]),
            'automation' => $this->automation($project, $m),
            'tickets' => $this->tickets($project, $m),
            'decide' => $request->user()->can('decideRelease', $project),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function automation(Project $project, Milestone $m): array
    {
        $runs = AutomationRun::query()->where('milestone_id', $m->id)->latest('started_at')->limit(20)->get();
        $stats = AutomationStatus::stats(array_values(array_map(intval(...), $runs->modelKeys())));

        return array_values($runs->map(fn (AutomationRun $r) => [
            'key' => "{$project->code}-A{$r->number}", 'name' => $r->name, 'date' => $r->started_at->toIso8601String(),
            'has_report' => $r->report_path !== null, 'stats' => $stats[$r->id],
        ])->all());
    }

    /**
     * Ticket gắn mốc này: việc còn mở lên trước, bug trước việc khác.
     *
     * @return array<string, mixed>
     */
    private function tickets(Project $project, Milestone $m): array
    {
        $all = WorkItem::query()->where('project_id', $project->id)->where('milestone_id', $m->id);

        return [
            'total' => (clone $all)->count(), 'open' => (clone $all)->open()->count(),
            'items' => (clone $all)->open()->with(['project', 'bug', 'assignee'])->orderByRaw("case when type = 'bug' then 0 else 1 end")->orderBy('sort_order')->limit(20)->get()
                ->map(fn (WorkItem $w) => [
                    'number' => $w->number, 'key' => "{$project->code}-{$w->number}", 'type' => $w->typeKey(), 'type_info' => TicketTypes::for($project)->info($w->typeKey()), 'title' => $w->title,
                    'status' => $w->status, 'status_info' => $w->statuses()->info($w->status), 'severity' => $w->bug?->severity?->value, 'assignee' => $w->assignee?->name,
                ])->all(),
        ];
    }

    /** Duyệt ngoại lệ cho một tiêu chí chưa đạt, hoặc chấm tiêu chí riêng của dự án */
    public function verdict(Request $request, Project $project, string $slug): RedirectResponse
    {
        $this->authorize('viewRuns', $project);
        $m = $this->find($project, $slug);
        $data = $request->validate([
            'id' => ['required', Rule::in(array_column($m->criteria ?? ExitCriteria::defaults(), 'id'))],
            'action' => ['required', Rule::in(['waive', 'unwaive', 'met', 'not_met', 'pending'])],
            'note' => [Rule::requiredIf($request->input('action') === 'waive'), 'nullable', 'string', 'max:2000'],
        ]);
        // ngoại lệ là chấp nhận rủi ro: chỉ người được quyết định release
        $this->authorize(in_array($data['action'], ['waive', 'unwaive'], true) ? 'decideRelease' : 'managePlans', $project);
        $this->checkText($request, ['note' => $data['note'] ?? null]);
        $verdicts = $m->verdicts ?? [];
        $own = $verdicts[$data['id']] ?? [];

        match ($data['action']) {
            'waive' => $own['waiver'] = ['note' => $data['note'], 'by' => $request->user()->name, 'at' => now()->toIso8601String()],
            'unwaive' => $own['waiver'] = null,
            'pending' => $own['manual'] = null,
            default => $own['manual'] = $data['action'],
        };
        $verdicts[$data['id']] = array_filter($own, fn ($v) => $v !== null);
        $m->forceFill(['verdicts' => array_filter($verdicts) ?: null, 'updated_by' => $request->user()->id])->save();
        activity('milestone')->causedBy($request->user())->performedOn($m)->event('criterion_'.$data['action'])
            ->withChanges(['attributes' => array_filter(['criterion' => $data['id'], 'note' => $data['note'] ?? null])])->log('criterion_'.$data['action']);

        return back();
    }

    /** Ghi quyết định go / no-go, kèm số liệu lúc đó để sau này đối chiếu */
    public function decide(Request $request, Project $project, string $slug): RedirectResponse
    {
        $this->authorize('decideRelease', $project);
        $m = $this->find($project, $slug);
        $data = $request->validate([
            'decision' => ['nullable', Rule::in(Milestone::DECISIONS)],
            // GO mà không nói rủi ro nào được chấp nhận thì sau này không ai biết đã cảnh báo hay chưa
            'note' => ['required_with:decision', 'nullable', 'string', 'max:5000'],
            'finish' => ['boolean'],
        ]);
        $this->checkText($request, ['note' => $data['note'] ?? null]);
        $decision = $data['decision'] ?? null;
        $m->forceFill([
            'decision' => $decision, 'decision_note' => $decision === null ? null : $data['note'], 'decided_by' => $decision === null ? null : $request->user()->id,
            'decided_at' => $decision === null ? null : now(), 'decision_snapshot' => $decision === null ? null : self::summary(ReleaseReport::build($project, $m)),
            'updated_by' => $request->user()->id,
            // ô kết thúc mốc: tick là Xong, bỏ tick ở mốc đã xong là mở lại
            ...(($data['finish'] ?? false) ? ['status' => 'done'] : (array_key_exists('finish', $data) && $m->status === 'done' ? ['status' => 'active'] : [])),
        ])->save();
        $this->toast('plans.toast.saved', ['name' => $m->name]);

        return back();
    }

    public function destroy(Request $request, Project $project, string $slug): RedirectResponse
    {
        $this->authorize('managePlans', $project);
        $m = $this->find($project, $slug);
        $m->moveToTrash($request->user());
        $this->toast('runs.toast.deleted', ['key' => $m->name]);

        return redirect("/projects/{$project->code}/plans");
    }

    private function save(Request $request, Project $project, Milestone $milestone): void
    {
        $slug = trim((string) $request->string('slug'));
        $request->merge(['slug' => Str::lower($slug !== '' ? $slug : self::slug((string) $request->string('name')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+([._-][a-z0-9]+)*$/', Rule::unique('milestones', 'slug')->where('project_id', $project->id)->ignore($milestone->id)],
            'version' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(Milestone::STATUSES)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'description' => ['nullable', 'string', 'max:20000'],
            'objectives' => ['nullable', 'string', 'max:20000'],
            'out_of_scope' => ['nullable', 'string', 'max:20000'],
            'scope' => ['present', 'array', 'list', 'max:500'],
            'scope.*.module_id' => ['required', 'integer'],
            'scope.*.platform' => ['required', Rule::enum(Platform::class)],
            ...ExitCriteria::rules(),
        ]);
        $this->checkText($request, array_intersect_key($data, array_flip(['name', 'description', 'objectives', 'out_of_scope'])));
        $modules = $project->modules()->pluck('id')->flip();

        if (array_filter($data['scope'], fn (array $p) => ! $modules->has($p['module_id'])) !== []) {
            throw ValidationException::withMessages(['scope' => __('tickets.error.module')]);
        }

        $had = array_column($milestone->criteria ?? [], 'id');
        // màn hình đặt id tạm cho tiêu chí mới, có thể trùng id của tiêu chí vừa xoá: id không có trong bản đang lưu là tiêu chí mới
        $data['criteria'] = ExitCriteria::normalize(array_values(array_map(fn (array $c) => isset(ExitCriteria::DEFAULTS[$c['id']]) || in_array($c['id'], $had, true) ? $c : [...$c, 'id' => 'new'], $data['criteria'])),
            array_map(strval(...), [...$had, ...array_keys($milestone->verdicts ?? [])]));

        // đổi ngưỡng khi đã bắt đầu chạy là việc phải nêu trong báo cáo (skills-test-summary-reporter)
        if ($milestone->exists && $milestone->status !== 'planned' && $data['criteria'] != ($milestone->criteria ?? ExitCriteria::defaults())) {
            $milestone->criteria_changed_at = now();
        }

        $milestone->fill($data);
        $milestone->forceFill(['updated_by' => $request->user()->id, 'created_by' => $milestone->created_by ?? $request->user()->id])->save();
    }

    /** "Release 2.0" → release_2.0 (mã mốc của repo skills) */
    private static function slug(string $name): string
    {
        $slug = (string) preg_replace(['/[^a-z0-9.]+/', '/[._]*_[._]*/', '/\.{2,}/'], ['_', '_', '.'], Str::lower(Str::ascii($name))); // "Sprint 12. Payment" → sprint_12_payment

        return trim(mb_substr(trim($slug, '_.'), 0, 60), '_.');
    }

    private function form(Request $request, Project $project, ?Milestone $m): Response
    {
        $pairs = TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->toBase()
            ->selectRaw('module_id, platform, count(*) as total')->groupBy('module_id', 'platform')->get();

        return Inertia::render('projects/plans/edit', [
            ...$this->shared($request, $project),
            'modules' => $project->modules()->get()->map(fn (Module $x) => [
                'id' => $x->id, 'prefix' => $x->prefix, 'name' => $x->name, 'cases' => $pairs->where('module_id', $x->id)->pluck('total', 'platform')->map(fn ($n) => (int) $n),
            ]),
            'milestone' => $m === null ? null : [
                ...self::props($m), 'description' => $m->description, 'objectives' => $m->objectives, 'out_of_scope' => $m->out_of_scope, 'scope' => $m->scope ?? [],
            ],
            'criteria' => $m->criteria ?? ExitCriteria::defaults(),
            'seen' => $m === null ? null : EditGuard::marks(self::values($m)),
        ]);
    }

    /** @return array<string, mixed> các ô của form, giá trị đang lưu */
    private static function values(Milestone $m): array
    {
        return [
            ...$m->only(['name', 'slug', 'version', 'status', 'description', 'objectives', 'out_of_scope']),
            'starts_on' => $m->starts_on?->format('Y-m-d'), 'due_on' => $m->due_on?->format('Y-m-d'),
            'scope' => $m->scope ?? [], 'criteria' => $m->criteria ?? ExitCriteria::defaults(),
        ];
    }

    private function find(Project $project, string $slug, bool $lock = false): Milestone
    {
        return Milestone::query()->where('project_id', $project->id)->where('slug', $slug)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    /** @return array<string, mixed> */
    public static function props(Milestone $m): array
    {
        return [
            ...$m->only(['id', 'slug', 'name', 'version', 'status', 'decision']),
            'starts_on' => $m->starts_on?->format('Y-m-d'), 'due_on' => $m->due_on?->format('Y-m-d'),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    public static function summary(array $report): array
    {
        return [
            'recommendation' => $report['recommendation'], 'total' => $report['total'], 'rate' => $report['rate'], 'bugs' => $report['bugs']['total'],
            'units' => count($report['units']), 'units_run' => $report['units_run'], 'criteria' => count($report['criteria']),
            'met' => count(array_filter($report['criteria'], fn (array $c) => $c['status'] === 'met')),
        ];
    }
}
