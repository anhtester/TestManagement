<?php

namespace App\Queries;

use App\Enums\Platform;
use App\Enums\RequirementStatus;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Support\Sort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** Lọc requirement: module, group (số của Story, hoặc none), status, platform, covered, q. */
class RequirementQuery extends AssetQuery
{
    /** Giá trị "không có Story" của bộ lọc Story */
    public const NO_STORY = 'none';

    /**
     * Bộ lọc nhận từ REST API và MCP.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [...self::COMMON,
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'status' => ['nullable', Rule::enum(RequirementStatus::class)],
            'covered' => ['nullable', Rule::in(['yes', 'no'])],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, int>
     */
    public static function page(Request $request, Project $project, array $filters, int $perPage = self::PER_PAGE, bool $sortable = false): LengthAwarePaginator
    {
        return self::pageOfIds($request, self::filtered($project, $filters), 'req_id', ['title'], $filters['q'] ?? '', $filters['open'] ?? '', $perPage, $sortable ? self::sortColumns() : []);
    }

    /** @return array<string, string|Closure> */
    private static function sortColumns(): array
    {
        return [
            'item' => self::itemOrder('requirements.req_id'),
            'status' => Sort::rank('requirements.status', ['active', 'changed', 'unverified', 'deprecated']),
            'test_cases' => function (Builder $query, string $dir): void {
                // cùng cách đếm với cột trên màn hình: bỏ test case Deprecated và trong thùng rác
                $query->orderBy(TestCase::query()->selectRaw('count(*)')
                    ->join('requirement_test_case', 'requirement_test_case.test_case_id', '=', 'test_cases.id')
                    ->whereColumn('requirement_test_case.requirement_id', 'requirements.id')
                    ->where('test_cases.is_deprecated', false), Sort::direction($dir));
            },
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Requirement>
     */
    public static function filtered(Project $project, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';

        return Requirement::query()->where('requirements.project_id', $project->id)
            ->when($f('module') !== '', fn ($q) => $q->whereIn('requirements.module_id', $project->modules()->reorder()->where('prefix', $f('module'))->select('id')))
            ->when($f('group') === self::NO_STORY, fn ($q) => $q->whereDoesntHave('story'))
            ->when(ctype_digit($f('group')), fn ($q) => $q->where('requirements.story_id', (int) $f('group')))
            ->when($f('status') !== '', fn ($q) => $q->where('requirements.status', $f('status')))
            ->when($f('platform') !== '', fn ($q) => $q->whereJsonContains('requirements.platforms', $f('platform')))
            // cùng phạm vi với độ phủ ở Tổng quan và Báo cáo; lọc đúng một trạng thái thì theo người dùng
            ->when($f('covered') !== '' && $f('status') === '', self::inScope(...))
            ->when($f('covered') === 'yes', fn ($q) => $q->whereHas('testCases', self::inUse(...)))
            ->when($f('covered') === 'no', fn ($q) => $q->whereDoesntHave('testCases', self::inUse(...)));
    }

    /**
     * Requirement tính vào độ phủ, một quy tắc cho Tổng quan, trang Requirement, Báo cáo (Traceability::coverage) và go / no-go
     * (người dùng chốt 03-01-2027 theo cách của Báo cáo): đã gỡ hay chưa kiểm chứng mà chưa có test case thì bỏ ra ngoài.
     *
     * @param  Builder<Requirement>  $query
     */
    public static function inScope(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNotIn('requirements.status', RequirementStatus::EXCUSED)->orWhereHas('testCases', self::inUse(...)));
    }

    /**
     * @param  Builder<Requirement>  $query
     * @return array{total: int, covered: int} requirement trong phạm vi và số đã có test case
     */
    public static function coverage(Builder $query): array
    {
        return ['total' => (clone $query)->tap(self::inScope(...))->count(), 'covered' => $query->whereHas('testCases', self::inUse(...))->count()];
    }

    /**
     * Test case Deprecated không tính là phủ.
     *
     * @param  Builder<TestCase>  $query
     */
    public static function inUse(Builder $query): void
    {
        $query->where('test_cases.is_deprecated', false);
    }
}
