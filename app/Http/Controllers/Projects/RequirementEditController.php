<?php

namespace App\Http\Controllers\Projects;

use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
use App\Enums\Platform;
use App\Enums\RequirementStatus;
use App\Http\Controllers\Controller;
use App\Ingest\AssetEditor;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Support\ListPage;
use App\Support\Undo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Tạo, sửa, xoá requirement, điểm chưa rõ (AMB), rủi ro (RISK) ngay trên web (người dùng yêu cầu 22-12-2026).
 * Cùng cổng nhập với file và API (AssetEditor): mã do server cấp, có phiên bản, hoàn tác được, xuất ra nhập lại không đổi.
 */
class RequirementEditController extends Controller
{
    /** Trang danh sách của từng loại */
    private const PAGES = ['requirement' => 'requirements', 'ambiguity' => 'requirements/ambiguities', 'risk' => 'requirements/risks'];

    public function store(Request $request, Project $project, string $kind, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('editRequirements', $project);
        $data = $this->validated($request, $project, $kind, creating: true);
        $module = $project->modules()->where('prefix', $data['module'])->firstOrFail();
        $key = $editor->create($project, $request->user(), $module, $kind, $this->row($kind, $data), $request->boolean('accept_suspects'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('assets.created', ['key' => $key])]);

        return redirect("/projects/{$project->code}/".self::PAGES[$kind].'?'.http_build_query(['module' => $module->prefix, 'open' => $key]));
    }

    public function update(Request $request, Project $project, string $kind, string $key, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('editRequirements', $project);
        $this->find($project, $kind, $key);
        $since = $request->validate(['version' => ['nullable', 'integer', 'min:1']])['version'] ?? null;
        $result = $editor->update($project, $request->user(), $kind, $key, $this->row($kind, $this->validated($request, $project, $kind)), $request->boolean('accept_suspects'), $since === null ? null : (int) $since);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($result === 'unchanged' ? 'assets.unchanged' : 'assets.saved', ['key' => $key])]);

        return back();
    }

    /** Vào thùng rác 30 ngày. Xoá requirement không xoá test case; phục hồi thì liên kết tự nối lại. */
    public function destroy(Request $request, Project $project, string $kind, string $key, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('deleteRequirements', $project);
        $model = $this->find($project, $kind, $key);
        $editor->trash($project, $request->user(), $key);
        Undo::flash(__('assets.trashed', ['key' => $key]), $project, $kind === 'requirement' ? 'requirement' : 'module_note', $model->id);

        $list = "/projects/{$project->code}/".self::PAGES[$kind];

        return ListPage::back($list, $list.'?'.http_build_query(['module' => $model->module?->prefix]));
    }

    /** Mục đang có (không ở thùng rác) */
    private function find(Project $project, string $kind, string $key): Requirement|ModuleNote
    {
        return $kind === 'requirement'
            ? Requirement::query()->where('project_id', $project->id)->where('req_id', $key)->with('module')->firstOrFail()
            : ModuleNote::query()->where('project_id', $project->id)->where('kind', $kind)->where('code', $key)->with('module')->firstOrFail();
    }

    /**
     * Sửa thì form chỉ gửi ô đã đổi: ô không gửi giữ nguyên.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, Project $project, string $kind, bool $creating = false): array
    {
        $text = ['nullable', 'string', 'max:20000'];
        $required = $creating ? ['required'] : ['sometimes', 'required'];
        $module = $creating ? ['module' => ['required', 'string', Rule::exists('modules', 'prefix')->where('project_id', $project->id)->whereNull('deleted_at')]] : [];

        return $request->validate([...$module, ...match ($kind) {
            'requirement' => [
                'title' => [...$required, 'string', 'max:500'],
                'description' => $text, 'acceptance_criteria' => $text, 'source' => $text,
                'status' => [...$required, Rule::enum(RequirementStatus::class)],
                'status_note' => ['nullable', 'string', 'max:255'],
                'platforms' => ['nullable', 'array', 'max:3'],
                'platforms.*' => [Rule::enum(Platform::class)],
            ],
            'ambiguity' => [
                'question' => [...$required, 'string', 'max:20000'],
                'impact' => $text, 'assumption' => $text, 'conclusion' => $text,
                'level' => ['nullable', Rule::enum(NoteLevel::class)],
                'status' => [...$required, Rule::enum(NoteStatus::class)],
                'status_note' => ['nullable', 'string', 'max:255'],
            ],
            default => [
                'title' => [...$required, 'string', 'max:20000'],
                'description' => $text, 'mitigation' => $text,
            ],
        }]);
    }

    /**
     * Trường của form → dòng lô JSON. Ô để trống là xoá trống.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function row(string $kind, array $data): array
    {
        $row = array_map(fn ($v) => $v === '' ? null : $v, array_diff_key($data, ['module' => 1]));

        if ($kind === 'requirement' && array_key_exists('platforms', $data)) {
            $row['platforms'] = array_values(array_unique($data['platforms'] ?? [])) ?: null;
        }

        return $row;
    }
}
