<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\WorkItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Nội dung từng phiên bản của một requirement, test case, AMB hoặc RISK, để so sánh hai phiên bản. */
class VersionController extends Controller
{
    /** Số phiên bản mới nhất trả về */
    private const LIMIT = 50;

    public function index(Request $request, Project $project, string $type, int $id): JsonResponse
    {
        $this->authorize($type === 'test_case' ? 'viewTestCases' : 'viewRequirements', $project);

        // mục trong thùng rác không mở được từ hai màn này, nên cũng không xem phiên bản ở đây
        $item = match ($type) {
            'requirement' => Requirement::query()->where('project_id', $project->id)->findOrFail($id),
            'test_case' => TestCase::query()->where('project_id', $project->id)->findOrFail($id),
            'project_document' => ProjectDocument::query()->where('project_id', $project->id)->findOrFail($id),
            default => ModuleNote::query()->where('project_id', $project->id)->findOrFail($id),
        };

        $versions = $item->versions()->with('author')->limit(self::LIMIT)->get();

        // requirement lưu Story bằng số: đổi ra mã để đọc được
        $stories = WorkItem::withTrashed()->where('project_id', $project->id)
            ->whereIn('id', $versions->pluck('snapshot.story_id')->filter()->unique())->get(['id', 'number', 'external_code'])->mapWithKeys(fn (WorkItem $w) => [$w->id => $w->external_code ?? "{$project->code}-{$w->number}"]);

        return response()->json(['data' => $versions->map(fn ($v) => [
            'version' => $v->version,
            'source' => $v->change_source,
            'author' => $v->author?->name,
            'changed' => $v->changed_fields,
            'created_at' => $v->created_at?->toIso8601String(),
            'snapshot' => isset($v->snapshot['story_id'])
                ? [...$v->snapshot, 'story_id' => $stories[$v->snapshot['story_id']] ?? null]
                : $v->snapshot,
        ])]);
    }
}
