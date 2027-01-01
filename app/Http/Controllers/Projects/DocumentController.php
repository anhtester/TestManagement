<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Ingest\AssetEditor;
use App\Models\Module;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Queries\DocumentQuery;
use App\Support\ListPage;
use App\Support\Preferences;
use App\Support\Undo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kho Tài liệu: file Markdown không phải bảng dữ liệu (test plan, hướng dẫn sử dụng, báo cáo phân tích…). Cùng cổng nhập với
 * requirement nên có phiên bản, lô, hoàn tác, thùng rác; quyền cũng dùng của requirement.
 */
class DocumentController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRequirements', $project);
        $data = $request->validate([...DocumentQuery::rules(), 'open' => ['nullable', 'string', 'max:255'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $filters = ['group' => '', ...array_map(fn (string $key) => (string) ($data[$key] ?? ''), ['module' => 'module', 'q' => 'q', 'open' => 'open'])];

        return Inertia::render('projects/documents', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'filters' => $filters,
            'tree' => fn () => $this->tree($project),
            'items' => fn () => $this->items($request, $project, $filters),
            'item' => fn () => $this->item($project, $filters['open']),
        ]);
    }

    public function store(Request $request, Project $project, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('editRequirements', $project);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'module' => ['nullable', 'string', Rule::exists('modules', 'prefix')->where('project_id', $project->id)->whereNull('deleted_at')],
            'content' => $this->contentRule(),
        ]);
        $module = $project->modules()->where('prefix', $data['module'] ?? '')->first();
        $path = $editor->createDocument($project, $request->user(), $module, $data['title'], (string) ($data['content'] ?? ''), $request->boolean('accept_suspects'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('documents.created', ['title' => $data['title']])]);

        return redirect("/projects/{$project->code}/requirements/documents?".http_build_query(['open' => $path]));
    }

    public function update(Request $request, Project $project, int $document, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('editRequirements', $project);
        $item = $this->find($project, $document);
        $data = $request->validate(['content' => ['required', ...array_slice($this->contentRule(), 1)], 'version' => ['nullable', 'integer', 'min:1']]);
        $since = isset($data['version']) ? (int) $data['version'] : null;
        $result = $editor->saveDocument($project, $request->user(), $item->path, $data['content'], $request->boolean('accept_suspects'), $since);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($result === 'unchanged' ? 'assets.unchanged' : 'assets.saved', ['key' => (string) $item->title])]);

        return back();
    }

    public function destroy(Request $request, Project $project, int $document, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('deleteRequirements', $project);
        $item = $this->find($project, $document);
        $editor->trash($project, $request->user(), $item->path);
        Undo::flash(__('assets.trashed', ['key' => (string) $item->title]), $project, 'project_document', $item->id);

        $list = "/projects/{$project->code}/requirements/documents";

        return ListPage::back($list, $list);
    }

    /** Tải nguyên văn file .md */
    public function download(Project $project, int $document): StreamedResponse
    {
        $this->authorize('viewRequirements', $project);
        $item = $this->find($project, $document);

        return response()->streamDownload(fn () => print ((string) $item->content), basename($item->path), ['Content-Type' => 'text/markdown; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return list<mixed> */
    private function contentRule(): array
    {
        return ['nullable', 'string', 'max:'.config('ingest.max_document_kb') * 1024];
    }

    private function find(Project $project, int $id): ProjectDocument
    {
        return ProjectDocument::query()->where('project_id', $project->id)->with('module')->findOrFail($id);
    }

    /** @return list<array<string, mixed>> */
    private function tree(Project $project): array
    {
        $counts = ProjectDocument::query()->where('project_id', $project->id)->toBase()
            ->selectRaw('coalesce(module_id, 0) as module, count(*) as total')->groupBy('module_id')->pluck('total', 'module');

        return [
            ['prefix' => DocumentQuery::NO_MODULE, 'name' => (string) __('documents.no_module'), 'count' => (int) ($counts[0] ?? 0), 'groups' => []],
            ...$project->modules()->get()->map(fn (Module $m) => [
                'prefix' => $m->prefix, 'name' => $m->name, 'count' => (int) ($counts[$m->id] ?? 0), 'groups' => [],
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function items(Request $request, Project $project, array $filters): array
    {
        $page = ListPage::clamp($request, fn () => DocumentQuery::page($request, $project, $filters, Preferences::perPage($request), sortable: true));
        $rows = ProjectDocument::query()->whereIn('id', $page->items())->with('module')->get(['id', 'path', 'title', 'module_id', 'updated_at'])->keyBy('id');

        return DocumentQuery::present($page, fn (int $id) => [
            'id' => $id, 'key' => $rows[$id]->path, 'title' => $rows[$id]->title,
            'module' => $rows[$id]->module?->prefix, 'updated_at' => $rows[$id]->updated_at?->toIso8601String(),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function item(Project $project, string $path): ?array
    {
        $d = $path === '' ? null : ProjectDocument::query()->where('project_id', $project->id)->where('path', $path)->with('module')->first();

        return $d === null ? null : [
            ...$d->only(['id', 'title', 'content', 'version']),
            'key' => $d->path,
            'updated_at' => $d->updated_at?->toIso8601String(),
            'module' => $d->module?->only(['prefix', 'name']),
        ];
    }
}
