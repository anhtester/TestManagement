<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Projects\ProjectController;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\Csv;
use App\Support\Preferences;
use App\Support\Sort;
use App\Support\UserAgent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Xem audit log. Toàn hệ thống: Admin, kèm xoá theo ngày và xoá tất cả. Theo project: PM (quyền audit.view), chỉ xem. Không ai sửa được.
 * Lịch sử của một requirement, test case, ticket: mọi thành viên (docs/PLAN.md mục 9.1).
 *
 * @phpstan-import-type AuditFilters from AuditTrail
 */
class AuditLogController extends Controller
{
    /** Số dòng mới nhất hiện trong hộp Lịch sử */
    private const HISTORY_LIMIT = 100;

    /** Quyền xem lịch sử của loại không có quyền xem riêng; requirement, test case dùng quyền xem của chính chúng */
    private const HISTORY_PERMISSION = [
        'work_item' => 'project.view', 'module_note' => 'requirement.view', 'project_document' => 'requirement.view', 'change_request' => 'requirement.view',
        'test_run' => 'test_case.view', 'automation_run' => 'test_case.view', 'milestone' => 'test_case.view', 'test_suite' => 'test_case.view', 'checklist' => 'test_case.view',
    ];

    public function index(Request $request): Response
    {
        abort_unless($request->user()->is_admin, 403);

        return $this->render($request, null);
    }

    public function project(Request $request, Project $project): Response
    {
        $this->authorize('viewAudit', $project);

        return $this->render($request, $project);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->is_admin, 403);

        return $this->csv($request, null);
    }

    /** Số dòng sẽ mất, để hộp thoại hiện trước khi xoá */
    public function clearable(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);

        return response()->json(['data' => AuditTrail::clearable($this->filters($request), $this->before($request))->count()]);
    }

    /**
     * Admin xoá nhật ký cho nhẹ: từ một ngày trở về trước, hoặc tất cả. Xoá hẳn, trong phạm vi bộ lọc đang bật; lần xoá được
     * ghi lại và dòng đó không xoá được.
     */
    public function clear(Request $request): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $filters = $this->filters($request);
        $before = $this->before($request);
        set_time_limit(600);
        $count = AuditTrail::clear($filters, $before);

        if ($count > 0) {
            $used = $this->used($filters);
            activity('audit')->causedBy($request->user())->event('audit_cleared')
                ->withProperties(['rows' => $count, ...($before !== null ? ['before' => $before] : []), ...($used !== [] ? ['filters' => $used] : [])])->log('audit_cleared');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('audit.clear.done', ['count' => $count])]);

        // về trang đầu, giữ bộ lọc và cách sắp xếp: trang đang đứng có thể không còn
        return redirect()->route('admin.audit.index', array_filter([...$filters, ...$request->only(['sort', 'dir'])], fn ($v) => is_string($v) && $v !== ''));
    }

    /** Ngày đã chọn để xoá; null là xoá tất cả, phải nói rõ bằng all=1 để thiếu ngày không thành xoá sạch */
    private function before(Request $request): ?string
    {
        $data = $request->validate([
            'before' => ['required_without:all', 'prohibits:all', 'date_format:Y-m-d'],
            'all' => ['sometimes', 'accepted'],
        ]);

        return $data['before'] ?? null;
    }

    public function exportProject(Request $request, Project $project): StreamedResponse
    {
        $this->authorize('viewAudit', $project);

        return $this->csv($request, $project);
    }

    /** Lịch sử một mục. Không trả IP, trình duyệt, email: đó là dữ liệu của audit log, chỉ PM và Admin xem. */
    public function history(Request $request, Project $project, string $type, int $id): JsonResponse
    {
        $this->authorize('view', $project);
        abort_unless(isset(AuditTrail::PROJECT_ITEMS[$type]), 404);

        // vai trò bị tắt quyền xem requirement / test case thì cũng không xem được lịch sử của chúng
        abort_unless($request->user()->canInProject($project, self::HISTORY_PERMISSION[$type] ?? $type.'.view'), 403);

        $model = AuditTrail::PROJECT_ITEMS[$type];
        $item = $model::withTrashed()->where('project_id', $project->id)->findOrFail($id);
        abort_if($item->purged_at !== null, 410); // đã xoá vĩnh viễn: nội dung không còn để xem

        $logs = AuditLog::query()->with('causer')
            ->where('subject_type', $model)->where('subject_id', $item->id)
            ->latest('id')->limit(self::HISTORY_LIMIT)->get();

        $changes = AuditTrail::readableChanges($logs);
        $changes = $request->user()->can('viewTestCases', $project) ? $changes : array_map(AuditTrail::withoutCases(...), $changes);

        return response()->json([
            'data' => $logs->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'log' => $l->log_name,
                'event' => $l->event ?? $l->description,
                'causer' => $l->causer instanceof User ? $l->causer->name : null,
                'changes' => $changes[$l->id],
                'created_at' => $l->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /** @return AuditFilters */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'log' => ['nullable', 'string', Rule::in(array_keys(AuditTrail::EVENTS))],
            'event' => ['nullable', 'string', Rule::in(AuditTrail::allEvents())],
            'causer' => ['nullable', 'string', 'regex:/^('.AuditTrail::SYSTEM.'|\d{1,18})$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:100'],
            'tz' => ['nullable', 'string', 'timezone:all_with_bc'],
        ]);

        return [
            'log' => $data['log'] ?? '',
            'event' => $data['event'] ?? '',
            'causer' => $data['causer'] ?? '',
            'from' => $data['from'] ?? '',
            'to' => $data['to'] ?? '',
            'q' => $data['q'] ?? '',
            'tz' => $data['tz'] ?? (string) config('app.timezone'),
        ];
    }

    /**
     * Bộ lọc đang bật, để ghi vào nhật ký.
     *
     * @param  AuditFilters  $filters
     * @return array<string, string>
     */
    private function used(array $filters): array
    {
        return array_filter($filters, fn ($v, $k) => $v !== '' && $k !== 'tz', ARRAY_FILTER_USE_BOTH);
    }

    private function render(Request $request, ?Project $project): Response
    {
        $filters = $this->filters($request);
        $logs = Sort::apply(AuditTrail::withRelations(AuditTrail::filter(AuditTrail::query($project), $filters))->latest('id'), $request, [
            'time' => 'id', 'group' => 'log_name', 'action' => 'event',
            'actor' => Sort::blankLast('activity_log.causer_id', User::query()->select('name')->whereColumn('users.id', 'activity_log.causer_id')),
        ])->paginate(Preferences::perPage($request))->withQueryString();
        $changes = AuditTrail::readableChanges($logs->items());
        // mục nhắc tới bấm được, khi người xem mở được dự án của nó
        $codes = $project !== null ? [$project->id => $project->code] : $request->user()->accessibleProjects()->pluck('code', 'projects.id')->all();
        $roles = $this->roles(collect($logs->items())->pluck('causer')->filter(fn ($c) => $c instanceof User)->unique('id')->values()->all(), $project);
        // số dòng của từng nhóm, theo đúng các bộ lọc còn lại
        $counts = AuditTrail::filter(AuditTrail::query($project), [...$filters, 'log' => ''])->toBase()
            ->groupBy('log_name')->selectRaw('log_name, count(*) as total')->pluck('total', 'log_name')->map(fn ($n) => (int) $n);

        return Inertia::render('audit/index', [
            'counts' => (object) $counts->all(),
            'project' => $project ? ProjectController::projectProps($project) : null,
            'can' => $project ? ProjectController::abilities($request->user(), $project) : null,
            'filters' => collect($filters)->except('tz')->all(),
            'events' => AuditTrail::EVENTS,
            // chỉ những người có mặt trong nhật ký của phạm vi này
            'causers' => User::query()
                ->whereIn('id', AuditTrail::query($project)->where('causer_type', User::class)->select('causer_id'))
                ->orderBy('name')->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email]),
            'logs' => $logs->through(fn (AuditLog $l) => [
                'id' => $l->id,
                'log' => $l->log_name,
                'event' => $l->event ?? $l->description,
                'subject_type' => AuditTrail::subjectType($l),
                'subject' => AuditTrail::subjectLabel($l),
                'url' => AuditTrail::subjectUrl($l, $codes),
                'causer' => $l->causer instanceof User ? [
                    'name' => $l->causer->name, 'email' => $l->causer->email, 'is_admin' => $l->causer->is_admin, 'roles' => $roles[$l->causer->id] ?? [],
                ] : null,
                'changes' => $changes[$l->id],
                'properties' => $l->properties->except(['user_agent', 'ip', 'method', 'path'])->all(),
                'request' => $l->properties->has('path') ? $l->properties->get('method').' '.$l->properties->get('path') : null,
                'ip' => $l->properties->get('ip'),
                'device' => UserAgent::describe($l->properties->get('user_agent')),
                'user_agent' => $l->properties->get('user_agent'),
                'created_at' => $l->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Vai trò của người làm: trong project đang xem, hoặc gộp mọi project ở nhật ký toàn hệ thống.
     *
     * @param  array<int, User>  $users
     * @return array<int, list<string>>
     */
    private function roles(array $users, ?Project $project): array
    {
        $rows = DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', array_column($users, 'id'))
            ->when($project !== null, fn ($q) => $q->where('project_id', $project?->id))->distinct()->get(['model_id', 'role_id']);
        $names = Role::query()->whereKey($rows->pluck('role_id')->unique())->get()->mapWithKeys(fn (Role $r) => [$r->id => $r->displayName()]);

        return $rows->groupBy('model_id')->map(fn ($own) => array_values($own->map(fn ($r) => (string) $names[$r->role_id])->sort()->all()))->all();
    }

    /** Xuất đúng những dòng đang lọc. Bản thân việc xuất cũng được ghi vào nhật ký. */
    private function csv(Request $request, ?Project $project): StreamedResponse
    {
        $filters = $this->filters($request);

        $entry = activity('audit')->causedBy($request->user())->event('exported')
            ->withProperties(['filters' => $this->used($filters)]);

        if ($project !== null) {
            $entry->performedOn($project);
        }

        $marker = $entry->log('exported');
        $before = $marker instanceof AuditLog ? $marker->id : null;

        // chỉ lấy các dòng có trước lúc bấm xuất, để file không đổi khi đang tải
        $logs = AuditTrail::withRelations(AuditTrail::filter(AuditTrail::query($project), $filters))
            ->when($before !== null, fn ($q) => $q->where('id', '<', $before));

        $headers = array_map(fn (string $key) => __($key), [
            'audit.time', 'audit.actor', 'audit.csv.email', 'audit.group', 'audit.action',
            'audit.csv.subject_type', 'audit.subject', 'audit.csv.changes', 'audit.csv.extra', 'audit.csv.request', 'audit.csv.ip', 'audit.csv.user_agent',
        ]);

        $rows = (function () use ($logs, $filters) {
            foreach ($logs->lazyByIdDesc(500)->chunk(500) as $chunk) {
                $chunk = $chunk->collect();
                $changes = AuditTrail::readableChanges($chunk);

                foreach ($chunk as $log) {
                    yield $this->csvRow($log, $changes[$log->id], $filters['tz']);
                }
            }
        })();

        $name = 'audit-log-'.($project ? strtolower($project->code).'-' : '').now($filters['tz'])->format('Y-m-d-His').'.csv';

        return Csv::download($name, $headers, $rows);
    }

    /**
     * @param  array<string, mixed>|null  $changes
     * @return list<string>
     */
    private function csvRow(AuditLog $log, ?array $changes, string $tz): array
    {
        $causer = $log->causer instanceof User ? $log->causer : null;
        $type = AuditTrail::subjectType($log);
        $old = (array) ($changes['old'] ?? []);
        $lines = [];

        foreach ((array) ($changes['attributes'] ?? []) as $field => $value) {
            $lines[] = $field.': '.(array_key_exists($field, $old) ? $this->json($old[$field]).' → ' : '').$this->json($value);
        }

        $extra = $log->properties->except(['ip', 'user_agent', 'method', 'path']);

        return [
            (string) $log->created_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s'),
            $causer !== null ? $causer->name : __('audit.system'),
            (string) $causer?->email,
            __('audit.log.'.$log->log_name),
            __('audit.event.'.($log->event ?? $log->description)),
            $type ? __('audit.type.'.$type) : '',
            (string) AuditTrail::subjectLabel($log),
            implode("\n", $lines),
            $extra->isEmpty() ? '' : $this->json($extra->all()),
            trim($log->properties->get('method').' '.$log->properties->get('path')),
            (string) $log->properties->get('ip'),
            (string) $log->properties->get('user_agent'),
        ];
    }

    private function json(mixed $value): string
    {
        return is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
