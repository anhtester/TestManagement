<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Ingest\IngestService;
use App\Ingest\MarkdownDocument;
use App\Ingest\Message;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Nhập Markdown của repo skills (docs/PLAN.md mục 2.2, 5.4). Trình duyệt đọc file rồi gửi nội dung dạng JSON, nên không
 * vướng giới hạn số file của PHP và không lưu file nào trên server. Xem trước và ghi nhận cùng một dữ liệu đầu vào.
 */
class ImportController extends Controller
{
    public function __construct(private IngestService $ingest) {}

    /** Các lô đã nhập: PM (và người có quyền hoàn tác mọi lô) thấy cả project, người khác thấy lô của mình. */
    public function index(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $user = $request->user();
        $all = $this->seesAll($user, $project);

        $batches = IngestBatch::query()->where('project_id', $project->id)
            ->when(! $all, fn ($q) => $q->where('user_id', $user->id))
            ->with('user')->latest('id')->paginate(30)->withQueryString();

        return Inertia::render('projects/imports/index', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'seesAll' => $all,
            'batches' => $batches->through(fn (IngestBatch $b) => $this->batchProps($b)),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        $this->authorize('import', $project);

        return Inertia::render('projects/imports/create', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'limits' => [
                'files' => (int) config('ingest.max_files'),
                'fileKb' => (int) config('ingest.max_file_kb'),
                'totalKb' => (int) config('ingest.max_total_kb'),
            ],
        ]);
    }

    public function preview(Request $request, Project $project): JsonResponse
    {
        $this->authorize('import', $project);
        [$documents, $acceptSuspects] = $this->input($request);

        return response()->json(['files' => $this->ingest->preview($project, $request->user(), $documents, $acceptSuspects)]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('import', $project);
        [$documents, $acceptSuspects] = $this->input($request);
        set_time_limit(300); // vài nghìn dòng trên shared hosting

        $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'blocked' => 0];

        foreach ($this->ingest->apply($project, $request->user(), $documents, $acceptSuspects) as $report) {
            foreach ($report['stats'] as $key => $count) {
                $stats[$key] += $count;
            }
        }

        Inertia::flash('toast', [
            'type' => $stats['blocked'] > 0 ? 'warning' : 'success',
            'message' => __('imports.done', $stats),
        ]);

        return redirect()->route('projects.imports.index', $project);
    }

    public function show(Request $request, Project $project, IngestBatch $batch): Response
    {
        $this->authorizeBatch($request, $project, $batch);
        $user = $request->user();

        return Inertia::render('projects/imports/show', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'batch' => [
                ...$this->batchProps($batch->load(['user', 'revertedBy'])),
                'messages' => $batch->messages ?? [],
                'reverted_by' => $batch->revertedBy?->name,
                'reverted_at' => $batch->reverted_at?->toIso8601String(),
                'can_revert' => $batch->status === 'applied' && $this->canRevert($user, $project, $batch)
                    && $batch->items()->whereIn('result', ['created', 'updated'])->exists(),
            ],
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

    /**
     * @return array{0: list<MarkdownDocument>, 1: bool}
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.config('ingest.max_files')],
            'files.*.path' => ['required', 'string', 'max:500', 'regex:/\.md$/i'],
            'files.*.content' => ['nullable', 'string'],
            'files.*.platform' => ['nullable', Rule::enum(Platform::class)],
            'accept_suspects' => ['boolean'],
        ]);

        $documents = [];
        $total = 0;

        foreach ($data['files'] as $file) {
            $content = (string) ($file['content'] ?? '');
            $name = basename($file['path']);
            $total += strlen($content);

            // file nhị phân đổi đuôi thành .md
            if (! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
                throw ValidationException::withMessages(['files' => Message::get('invalid_file', ['name' => $name])]);
            }

            if (strlen($content) > config('ingest.max_file_kb') * 1024) {
                throw ValidationException::withMessages(['files' => Message::get('too_large', ['name' => $name, 'mb' => config('ingest.max_file_kb') / 1024])]);
            }

            $documents[] = new MarkdownDocument(
                str_replace('\\', '/', $file['path']),
                $content,
                isset($file['platform']) ? Platform::from($file['platform']) : null,
            );
        }

        if ($total > config('ingest.max_total_kb') * 1024) {
            throw ValidationException::withMessages(['files' => Message::get('total_too_large', ['mb' => config('ingest.max_total_kb') / 1024])]);
        }

        return [$documents, (bool) ($data['accept_suspects'] ?? false)];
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
            'created_at' => $b->created_at?->toIso8601String(),
        ];
    }

    private function seesAll(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'batch.review') || $user->canInProject($project, 'batch.revert_any');
    }

    /** PM hoàn tác mọi lô; người khác hoàn tác lô của mình (docs/PLAN.md mục 9.1) */
    private function canRevert(User $user, Project $project, IngestBatch $batch): bool
    {
        return $user->canInProject($project, 'batch.revert_any')
            || ($batch->user_id === $user->id && $user->can('import', $project));
    }

    private function authorizeBatch(Request $request, Project $project, IngestBatch $batch): void
    {
        $this->authorize('view', $project);
        abort_unless($batch->project_id === $project->id, 404);
        abort_unless($batch->user_id === $request->user()->id || $this->seesAll($request->user(), $project), 403);
    }
}
