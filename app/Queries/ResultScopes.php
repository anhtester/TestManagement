<?php

namespace App\Queries;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\RunEnvironment;
use App\Models\TestRun;

/** Phạm vi kết quả để chọn ở bộ lọc: mốc release và môi trường (khai trong dự án, hoặc đã dùng ở một lần chạy). */
class ResultScopes
{
    /** @return array{milestones: list<array{value: string, label: string}>, environments: list<string>} */
    public static function for(Project $project): array
    {
        return [
            'milestones' => array_values(Milestone::query()->where('project_id', $project->id)->orderByDesc('id')->get(['slug', 'name'])
                ->map(fn (Milestone $m) => ['value' => $m->slug, 'label' => $m->name])->all()),
            'environments' => array_values(RunEnvironment::query()->where('project_id', $project->id)->where('kind', 'environment')->pluck('name')
                ->merge(TestRun::query()->where('project_id', $project->id)->whereNotNull('environment')->where('environment', '!=', '')->distinct()->pluck('environment'))
                ->map(fn ($e) => (string) $e)->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->all()),
        ];
    }
}
