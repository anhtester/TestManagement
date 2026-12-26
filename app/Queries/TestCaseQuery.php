<?php

namespace App\Queries;

use App\Automation\AutomationStatus;
use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\ReviewStatus;
use App\Enums\RiskLevel;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestCase;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Reports\TestTrends;
use App\Support\Search;
use App\Support\Sort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lọc test case: module, group ("mã|tên"), platform, priority, risk, automation, round, review, tag, state, q; theo kết quả:
 * result (gần nhất, trong milestone / environment nếu có), trend, script; theo liên kết: linked, req_id, req_module, suite.
 * Mọi con số ở Tổng quan và Báo cáo mở danh sách này nên phải đếm bằng đúng các lớp mà báo cáo dùng.
 */
class TestCaseQuery extends AssetQuery
{
    /** Risk Level High hoặc Critical, như trang Rủi ro release */
    public const SERIOUS = 'serious';

    /** ran: đã có kết quả bất kỳ, kể cả Skipped */
    public const RESULTS = ['pass', 'fail', 'blocked', 'skipped', 'ran', 'untested'];

    /**
     * Xu hướng qua các lần chạy tay (TestTrends, bỏ qua Skipped) => các loại gộp vào; null: xét kết quả thật gần nhất.
     * Cùng cách gộp với trang Xu hướng lỗi và Rủi ro release.
     */
    public const TRENDS = ['new_fail' => ['new_fail'], 'repeated' => ['repeated'], 'flip' => ['flip'], 'fail_once' => ['fail_once'], 'blocked' => ['blocked'], 'shaky' => ['new_fail', 'flip'], 'failing' => null, 'judged' => null];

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
            'risk' => ['nullable', Rule::in([...array_column(RiskLevel::cases(), 'value'), self::SERIOUS])],
            'automation' => ['nullable', Rule::enum(Automation::class)],
            'review' => ['nullable', Rule::enum(ReviewStatus::class)],
            'tag' => ['nullable', 'string', 'max:100'],
            'round' => ['nullable', Rule::in(['V1', 'V2', 'V3', 'V4'])],
            'state' => ['nullable', Rule::in(['active', 'deprecated'])],
            'flag' => ['nullable', Rule::in(['review'])], // có change request chờ xử lý
            'result' => ['nullable', Rule::in(self::RESULTS)],
            'milestone' => ['nullable', 'string', 'max:120'],   // slug: result chỉ tính lần chạy thuộc mốc
            'environment' => ['nullable', 'string', 'max:500'], // result chỉ tính lần chạy trên môi trường này
            'trend' => ['nullable', Rule::in(array_keys(self::TRENDS))],
            'script' => ['nullable', Rule::in(['yes', 'no'])],  // đã có script automation gửi kết quả về
            'linked' => ['nullable', Rule::in(['yes', 'no'])],  // có gắn requirement
            'req_id' => ['nullable', 'string', 'max:60'],
            'req_module' => ['nullable', 'string', 'max:30'],   // gắn requirement của module này (test case có thể thuộc module khác)
            'suite' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @param  bool  $sortable  cho sắp theo cột ghi trên địa chỉ (chỉ web)
     * @return LengthAwarePaginator<int, int>
     */
    public static function page(Request $request, Project $project, array $filters, int $perPage = self::PER_PAGE, bool $sortable = false): LengthAwarePaginator
    {
        return self::pageOfIds($request, self::filtered($project, $filters), 'tc_id', ['scenario', 'req_ids', 'group_name', 'tags'], $filters['q'] ?? '', $filters['open'] ?? '', $perPage, $sortable ? self::sortColumns() : []);
    }

    /** @return array<string, string|Closure> */
    private static function sortColumns(): array
    {
        return [
            'item' => self::itemOrder('test_cases.tc_id'),
            'priority' => Sort::rank('test_cases.priority', ['low', 'medium', 'high', 'critical']),
            'platform' => 'test_cases.platform',
            'automation' => Sort::rank('test_cases.automation', ['no', 'partial', 'yes']),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<TestCase>
     */
    public static function filtered(Project $project, array $filters): Builder
    {
        $filters += array_fill_keys(['module', 'group', 'tag', 'state', 'flag', 'result', 'milestone', 'environment', 'trend', 'script', 'linked', 'req_id', 'req_module', 'suite', ...array_keys(self::COLUMNS)], '');
        $query = TestCase::query()->where('test_cases.project_id', $project->id);

        if ($filters['module'] !== '') {
            $query->whereIn('test_cases.module_id', $project->modules()->reorder()->where('prefix', $filters['module'])->select('id'));
        }

        if ($filters['group'] !== '') {
            [$code, $name] = array_pad(explode('|', $filters['group'], 2), 2, '');
            $query->where('test_cases.group_code', $code === '' ? null : $code)->where('test_cases.group_name', $name === '' ? null : $name);
        }

        foreach (self::COLUMNS as $filter => $column) {
            if ($filter === 'risk' && $filters[$filter] === self::SERIOUS) {
                $query->whereIn('test_cases.risk_level', [RiskLevel::High, RiskLevel::Critical]);
            } elseif ($filters[$filter] !== '') {
                $query->where("test_cases.{$column}", $filters[$filter]);
            }
        }

        if ($filters['tag'] !== '') {
            $query->whereJsonContains('test_cases.tags', $filters['tag']);
        }

        if ($filters['state'] !== '') {
            $query->where('test_cases.is_deprecated', $filters['state'] === 'deprecated');
        }

        // báo cáo không tính Deprecated: lọc theo số liệu của báo cáo thì cũng vậy, trừ khi người dùng chọn rõ trạng thái
        if ($filters['state'] === '' && $filters['result'].$filters['milestone'].$filters['environment'].$filters['trend'].$filters['script'].$filters['linked'].$filters['req_module'] !== '') {
            $query->where('test_cases.is_deprecated', false);
        }

        // chọn riêng mốc release hay môi trường cũng là lọc: những test case đã chạy ở đó
        if ($filters['result'].$filters['milestone'].$filters['environment'] !== '') {
            self::byResult($query, $project, $filters);
        }

        if ($filters['trend'] !== '') {
            $kinds = self::TRENDS[$filters['trend']];
            $query->whereIn('test_cases.id', array_keys(array_filter(TestTrends::for($project), fn (array $t): bool => match (true) {
                $kinds !== null => in_array($t['kind'], $kinds, true), $filters['trend'] === 'failing' => $t['last'] === 'fail', default => true
            })));
        }

        if ($filters['script'] !== '') {
            $query->whereIn('test_cases.tc_id', array_map(strval(...), array_keys(AutomationStatus::for($project))), not: $filters['script'] === 'no');
        }

        if ($filters['linked'] !== '') {
            $filters['linked'] === 'yes' ? $query->whereHas('requirements') : $query->whereDoesntHave('requirements');
        }

        if ($filters['req_id'] !== '') {
            $query->whereHas('requirements', fn ($q) => $q->where('req_id', $filters['req_id']));
        }

        if ($filters['req_module'] !== '') {
            $query->whereHas('requirements', fn ($q) => $q->whereIn('requirements.module_id', $project->modules()->reorder()->where('prefix', $filters['req_module'])->select('id')));
        }

        if ($filters['suite'] !== '') {
            $query->whereIn('test_cases.id', DB::table('test_case_test_suite')->join('test_suites', 'test_suites.id', '=', 'test_suite_id')
                ->where('test_suites.project_id', $project->id)->where('test_suites.id', (int) $filters['suite'])->select('test_case_id'));
        }

        if ($filters['flag'] === 'review') {
            $query->whereIn('test_cases.tc_id', self::flagged($project)->select('tc_key'));
        }

        return $query;
    }

    /**
     * Số test case theo kết quả gần nhất trong phạm vi đang lọc (bỏ qua bộ lọc kết quả), kèm TC ID của các mục Fail, Blocked
     * để chạy lại ngay trên web.
     *
     * @param  array<string, string>  $filters
     * @return array{counts: array<string, int>, keys: array<string, list<string>>}
     */
    public static function latest(Project $project, array $filters = [], int $max = 2000): array
    {
        $milestone = ($filters['milestone'] ?? '') === '' ? null : Milestone::query()->where('project_id', $project->id)->where('slug', $filters['milestone'])->first();
        $latest = LatestResults::for($project, null, $milestone, environment: ($filters['environment'] ?? '') ?: null);
        $counts = array_fill_keys(['pass', 'fail', 'blocked', 'skipped', 'untested'], 0);
        $keys = ['fail' => [], 'blocked' => []];
        $cases = self::filtered($project, [...$filters, 'result' => '', 'milestone' => '', 'environment' => ''])->where('test_cases.is_deprecated', false);

        $words = Search::words($filters['q'] ?? '');

        foreach ($cases->orderByRaw('length(tc_id)')->orderBy('tc_id')->toBase()->select(['test_cases.id', 'tc_id', 'scenario', 'req_ids', 'group_name', 'tags'])->cursor() as $case) {
            // đang tìm chữ thì chỉ đếm mục khớp, để nút chạy lại chạy đúng những gì đang thấy
            if ($words !== [] && ! Search::matches($words, $case->tc_id, $case->scenario, self::searchable($case->req_ids), $case->group_name, self::searchable($case->tags))) {
                continue;
            }

            $result = $latest->get((int) $case->id)->result ?? 'untested';
            $counts[$result]++;

            if (isset($keys[$result]) && count($keys[$result]) < $max) {
                $keys[$result][] = (string) $case->tc_id;
            }
        }

        return ['counts' => $counts, 'keys' => $keys];
    }

    /**
     * Kết quả gần nhất, đúng lớp mà Tổng quan và Báo cáo dùng. Mốc release không có thì bỏ qua, như trang báo cáo.
     *
     * @param  Builder<TestCase>  $query
     * @param  array<string, string>  $filters
     */
    private static function byResult(Builder $query, Project $project, array $filters): void
    {
        $milestone = $filters['milestone'] === '' ? null : Milestone::query()->where('project_id', $project->id)->where('slug', $filters['milestone'])->first();
        $latest = LatestResults::for($project, null, $milestone, environment: $filters['environment'] ?: null);
        $wanted = $filters['result'] ?: 'ran';
        $ids = in_array($wanted, ['ran', 'untested'], true) ? $latest->keys() : $latest->where('result', $wanted)->keys();
        $query->whereIn('test_cases.id', $ids->all(), not: $wanted === 'untested');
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
