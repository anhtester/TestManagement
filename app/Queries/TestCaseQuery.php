<?php

namespace App\Queries;

use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestCase;
use App\Models\Project;
use App\Models\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** Lọc test case: module, group ("mã|tên"), platform, priority, risk, automation, round, review, tag, state, q. */
class TestCaseQuery extends AssetQuery
{
    /** Các bộ lọc so thẳng với một cột */
    private const COLUMNS = ['platform' => 'platform', 'priority' => 'priority', 'risk' => 'risk_level', 'automation' => 'automation', 'round' => 'round', 'review' => 'review_status'];

    /**
     * Bộ lọc nhận từ REST API và MCP.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [...self::COMMON,
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'automation' => ['nullable', Rule::enum(Automation::class)],
            'tag' => ['nullable', 'string', 'max:100'],
            'round' => ['nullable', Rule::in(['V1', 'V2', 'V3', 'V4'])],
            'state' => ['nullable', Rule::in(['active', 'deprecated'])],
            'flag' => ['nullable', Rule::in(['review'])], // có change request chờ xử lý
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, int>
     */
    public static function page(Request $request, Project $project, array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return self::pageOfIds($request, self::filtered($project, $filters), 'tc_id', ['scenario', 'req_ids', 'group_name', 'tags'], $filters['q'] ?? '', $filters['open'] ?? '', $perPage);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<TestCase>
     */
    public static function filtered(Project $project, array $filters): Builder
    {
        $filters += array_fill_keys(['module', 'group', 'tag', 'state', 'flag', ...array_keys(self::COLUMNS)], '');
        $query = TestCase::query()->where('test_cases.project_id', $project->id);

        if ($filters['module'] !== '') {
            $query->whereIn('test_cases.module_id', $project->modules()->reorder()->where('prefix', $filters['module'])->select('id'));
        }

        if ($filters['group'] !== '') {
            [$code, $name] = array_pad(explode('|', $filters['group'], 2), 2, '');
            $query->where('test_cases.group_code', $code === '' ? null : $code)->where('test_cases.group_name', $name === '' ? null : $name);
        }

        foreach (self::COLUMNS as $filter => $column) {
            if ($filters[$filter] !== '') {
                $query->where("test_cases.{$column}", $filters[$filter]);
            }
        }

        if ($filters['tag'] !== '') {
            $query->whereJsonContains('test_cases.tags', $filters['tag']);
        }

        if ($filters['state'] !== '') {
            $query->where('test_cases.is_deprecated', $filters['state'] === 'deprecated');
        }

        if ($filters['flag'] === 'review') {
            $query->whereIn('test_cases.tc_id', self::flagged($project)->select('tc_key'));
        }

        return $query;
    }

    /**
     * Việc còn mở của mọi change request trong project (không tính change request trong thùng rác).
     *
     * @return Builder<ChangeRequestCase>
     */
    public static function flagged(Project $project): Builder
    {
        return ChangeRequestCase::query()->where('status', 'open')->whereNotNull('tc_key')
            ->whereIn('change_request_id', ChangeRequest::query()->where('project_id', $project->id)->select('id'));
    }
}
