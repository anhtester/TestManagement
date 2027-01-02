<?php

namespace App\Http\Controllers\Projects;

use App\Export\ExcelFile;
use App\Http\Controllers\Controller;
use App\Ingest\ImportFiles;
use App\Ingest\IngestService;
use App\Ingest\MarkdownTables;
use App\Ingest\Origin;
use App\Ingest\PushService;
use App\Ingest\TableDocument;
use App\Ingest\TextDocument;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Project;
use App\Models\User;
use App\Support\Preferences;
use App\Support\Sort;
use App\Support\Undo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Nhập Markdown của repo skills (docs/PLAN.md mục 2.2, 5.4). Trình duyệt đọc file rồi gửi nội dung dạng JSON, nên không
 * vướng giới hạn số file của PHP và không lưu file nào trên server. Xem trước và ghi nhận cùng một dữ liệu đầu vào.
 */
class ImportController extends Controller
{
    private const STATUSES = ['pending_review', 'applied', 'reverted', 'rejected', 'blocked'];

    private const SOURCES = ['upload_md', 'upload_xlsx', 'upload_ci', 'github', 'api', 'mcp'];

    public function __construct(private IngestService $ingest, private PushService $push) {}

    /** Các lô đã nhập: PM (và người có quyền hoàn tác mọi lô) thấy cả project, người khác thấy lô của mình. */
    public function index(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $user = $request->user();
        $all = self::seesAll($user, $project);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'source' => ['nullable', Rule::in(self::SOURCES)],
        ]);
        $visible = fn () => self::visible($user, $project);

        $batches = $visible()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->with(['user', 'token'])->latest('id');
        $batches = Sort::apply($batches, $request, [
            'time' => 'id', 'file' => Sort::blankLast('file_name'), 'status' => Sort::rank('status', self::STATUSES),
        ])->paginate(Preferences::perPage($request))->withQueryString();

        return Inertia::render('projects/imports/index', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'seesAll' => $all,
            'filters' => ['status' => $filters['status'] ?? '', 'source' => $filters['source'] ?? ''],
            'statuses' => self::STATUSES,
            'sources' => self::SOURCES,
            'pending' => $visible()->where('status', 'pending_review')->count(),
            'batches' => $batches->through(fn (IngestBatch $b) => $this->batchProps($b)),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        $this->authorize('import', $project);

        return Inertia::render('projects/imports/create', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
        ]);
    }

    /** File mẫu Markdown hoặc Excel (?format=xlsx, cùng dữ liệu ví dụ), mã project điền sẵn vào TC ID. Module trong mẫu là SAMPLE nên không đụng tới module thật. */
    public function template(Request $request, Project $project, string $kind): HttpResponse
    {
        $this->authorize('view', $project);
        $markdown = str_replace('{{CODE}}', $project->code, (string) file_get_contents(resource_path("templates/import/{$kind}.md")));

        if ($request->query('format') === 'xlsx') {
            $columns = $kind === 'test_cases' ? TableDocument::TEST_CASE_COLUMNS : TableDocument::REQUIREMENT_COLUMNS;
            $tables = array_filter(MarkdownTables::read($markdown), fn (array $table) => $table['headers'] === $columns);
            $rows = array_merge(...array_map(fn (array $table) => array_map(fn (array $row) => array_values($row['cells']), $table['rows']), array_values($tables)));

            return response(ExcelFile::content($kind === 'test_cases' ? 'TestCases' : 'Requirements', $columns, $rows), 200, [
                'Content-Type' => ExcelFile::MIME,
                'Content-Disposition' => 'attachment; filename="'.$kind.'_sample_web.xlsx"',
            ]);
        }

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$kind.'_sample_web.md"',
        ]);
    }

    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorize('import', $project);
        [$documents, $acceptSuspects, $origin] = $this->input($request);

        return response()->json(['files' => $this->ingest->preview($project, $request->user(), $documents, $acceptSuspects, $origin)]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('import', $project);
        [$documents, $acceptSuspects, $origin] = $this->input($request);
        set_time_limit(300); // vài nghìn dòng trên shared hosting

        $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'blocked' => 0];
        $batches = [];

        foreach ($this->ingest->apply($project, $request->user(), $documents, $acceptSuspects, $origin) as $report) {
            foreach ($report['stats'] as $key => $count) {
                $stats[$key] += $count;
            }

            $batches[] = $report['batch'];
        }

        $type = $stats['blocked'] > 0 ? 'warning' : 'success';
        $message = __($stats['blocked'] > 0 ? 'imports.done_blocked' : 'imports.done', $stats);
        $batches = array_values(array_filter($batches));

        // một file là một lô: hoàn tác được ngay từ thông báo, không phải đi tìm lô
        count($batches) === 1 && $stats['created'] + $stats['updated'] > 0
            ? Undo::batch($message, $project, $batches[0], $type)
            : Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        // nhập từ hộp thoại trên trang Test case, Requirement…: ở lại trang đó, danh sách tự có mục mới
        return $request->boolean('stay') ? back() : redirect()->route('projects.imports.index', $project);
    }

    public function show(Request $request, Project $project, IngestBatch $batch): Response
    {
        $this->authorizeBatch($request, $project, $batch);
        $user = $request->user();

        return Inertia::render('projects/imports/show', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'batch' => [
                ...$this->batchProps($batch->load(['user', 'token', 'revertedBy', 'reviewedBy'])),
                'review_reason' => $batch->review_reason,
                'reviewed_by' => $batch->reviewedBy?->name,
                'reviewed_at' => $batch->reviewed_at?->toIso8601String(),
                'can_review' => $batch->status === 'pending_review' && $user->can('reviewBatches', $project),
                // người gửi đã xoá tài khoản: không còn ai đứng tên để ghi, chỉ từ chối được
                'orphan' => $batch->status === 'pending_review' && $batch->user === null,
                'messages' => $batch->messages ?? [],
                'reverted_by' => $batch->revertedBy?->name,
                'reverted_at' => $batch->reverted_at?->toIso8601String(),
                'can_revert' => $batch->status === 'applied' && $this->canRevert($user, $project, $batch)
                    && $batch->items()->whereIn('result', ['created', 'updated', 'deleted'])->exists(),
            ],
            // lô đang chờ: nội dung sẽ đổi gì, tính trên dữ liệu hiện tại
            'plan' => $this->push->plan($batch)['rows'] ?? null,
            'items' => $batch->items()->orderBy('id')->get()->map(fn (IngestBatchItem $i) => [
                'id' => $i->id,
                'line' => $i->row_no,
                'type' => $i->entity_type,
                'key' => $i->entity_key,
                'result' => $i->result,
                'version_before' => $i->version_before,
                'version_after' => $i->version_after,
                'message' => $i->message,
            ]),
        ]);
    }

    public function revert(Request $request, Project $project, IngestBatch $batch): RedirectResponse
    {
        $this->authorizeBatch($request, $project, $batch);
        abort_unless($this->canRevert($request->user(), $project, $batch), 403);
        set_time_limit(300);

        $count = $this->ingest->revert($batch, $request->user());
        Inertia::flash('toast', ['type' => $count['skipped'] > 0 ? 'warning' : 'success', 'message' => __('imports.reverted', $count)]);

        return back();
    }

    public function approve(Request $request, Project $project, IngestBatch $batch): RedirectResponse
    {
        $this->authorizeReview($project, $batch);
        set_time_limit(300);
        $batch = $this->push->approve($batch, $request->user());
        $stats = $batch->stats ?? [];
        Inertia::flash('toast', ['type' => ($stats['blocked'] ?? 0) > 0 ? 'warning' : 'success', 'message' => __('imports.approved', $stats)]);

        return back();
    }

    public function reject(Request $request, Project $project, IngestBatch $batch): RedirectResponse
    {
        $this->authorizeReview($project, $batch);
        $this->push->reject($batch, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('imports.rejected')]);

        return back();
    }

    private function authorizeReview(Project $project, IngestBatch $batch): void
    {
        $this->authorize('reviewBatches', $project);
        abort_unless($batch->project_id === $project->id, 404);
    }

    /**
     * @return array{0: list<TableDocument>, 1: bool, 2: Origin}
     */
    private function input(Request $request): array
    {
        $data = $request->validate([...ImportFiles::rules(excel: true), 'accept_suspects' => ['boolean'], 'overwrite_web' => ['boolean'], 'stay' => ['boolean']]);
        $documents = ImportFiles::read(array_values($data['files']));

        // nhập ngay trên trang Test case, Requirement…: file không có bảng nào đọc được thì không âm thầm thành tài liệu
        if ($data['stay'] ?? false) {
            $documents = array_map(fn (TableDocument $d) => $d instanceof TextDocument ? $d->withoutDocument() : $d, $documents);
        }

        return [$documents, (bool) ($data['accept_suspects'] ?? false), new Origin(overwriteWeb: (bool) ($data['overwrite_web'] ?? false))];
    }

    /** @return array<string, mixed> */
    private function batchProps(IngestBatch $b): array
    {
        return [
            'code' => $b->code,
            'kind' => $b->kind,
            'source' => $b->source,
            'file' => $b->file_name,
            'platform' => $b->platform,
            'status' => $b->status,
            'stats' => $b->stats ?? [],
            'user' => $b->user?->name,
            'token' => $b->token?->name,
            'agent' => $b->agent,
            'model' => $b->model,
            'created_at' => $b->created_at?->toIso8601String(),
        ];
    }

    private static function seesAll(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'batch.review') || $user->canInProject($project, 'batch.revert_any');
    }

    /**
     * Các lô người này thấy ở danh sách; trang Tổng quan đếm bằng chính truy vấn này.
     *
     * @return Builder<IngestBatch>
     */
    public static function visible(User $user, Project $project): Builder
    {
        return IngestBatch::query()->where('project_id', $project->id)->when(! self::seesAll($user, $project), fn ($q) => $q->where('user_id', $user->id));
    }

    /** PM hoàn tác mọi lô; người khác hoàn tác lô của mình (docs/PLAN.md mục 9.1) */
    private function canRevert(User $user, Project $project, IngestBatch $batch): bool
    {
        return $user->canInProject($project, 'batch.revert_any')
            || ($batch->user_id === $user->id && $this->mayWrite($user, $project, $batch));
    }

    /** Còn quyền ghi loại dữ liệu của lô: người đã bị hạ quyền thì không đổi dữ liệu bằng cách hoàn tác lô cũ */
    private function mayWrite(User $user, Project $project, IngestBatch $batch): bool
    {
        $needed = match ($batch->kind) {
            'comments' => ['comment.create'],
            'work_items' => ['epic_story.edit', 'task.create', 'task.edit_any', 'bug.create', 'bug.edit'],
            'test_cases' => ['test_case.edit', 'test_case.import'],
            'requirements', 'stories', 'notes', 'documents', 'change_request' => ['requirement.edit', 'requirement.import'],
            'trash' => ['requirement.delete', 'test_case.delete', 'bug.delete', 'task.delete_any', 'epic_story.delete', 'task.create', 'test_run.manage', 'plan.manage'],
            default => null,
        };

        return $user->can('import', $project) || ($needed !== null && collect($needed)->contains(fn (string $p): bool => $user->canInProject($project, $p)));
    }

    private function authorizeBatch(Request $request, Project $project, IngestBatch $batch): void
    {
        $this->authorize('view', $project);
        abort_unless($batch->project_id === $project->id, 404);
        abort_unless($batch->user_id === $request->user()->id || self::seesAll($request->user(), $project), 403);
    }
}
