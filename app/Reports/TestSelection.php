<?php

namespace App\Reports;

use App\Enums\WorkItemStatus;
use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase;
use App\WorkItems\Statuses;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chọn test theo thay đổi và quỹ thời gian, đúng thang điểm của repo skills
 * (skills-quality-insights/references/scoring.md mục 3, scripts/quality-insights/qi.py select).
 *
 * Nhóm: 0 Bắt buộc (trỏ REQ đổi, mới fail, bug đã fix chờ retest) → 1 Smoke → 2 Theo điểm. Nhóm Bắt buộc luôn lấy,
 * kể cả khi vượt quỹ; nhóm sau lấy tới khi hết quỹ. Lý do trả về dạng mã + tham số để giao diện dịch.
 *
 * @phpstan-type Reason array{0: string, 1?: string|int}
 * @phpstan-type Pick array{id: int, tc: string, scenario: string|null, module: string, platform: string, score: int, tier: int, why: list<Reason>, minutes: float, estimated: bool, reqs: list<string>, last: string|null}
 */
class TestSelection
{
    /** Phút cho một test case khi đơn vị chưa có lần chạy nào đo được thời lượng */
    public const DEFAULT_MINUTES = 4.0;

    private const LEVEL = ['critical' => 20, 'high' => 15, 'medium' => 8, 'low' => 3];

    private const PRIORITY = ['critical' => 15, 'high' => 10, 'medium' => 5, 'low' => 2];

    /**
     * @param  list<int>  $changeIds  change request
     * @param  list<string>  $reqIds  REQ đổi, ngoài các change request
     * @param  list<string>  $modules  prefix module; có thay đổi thì module không có REQ đổi là module phụ thuộc
     * @return array<string, mixed>
     */
    public static function build(Project $project, array $changeIds, array $reqIds, array $modules, ?string $platform, ?float $budget): array
    {
        $changed = array_fill_keys($reqIds, true);
        $removed = [];

        foreach (DB::table('change_request_requirements')->join('change_requests', 'change_requests.id', '=', 'change_request_requirements.change_request_id')
            ->where('change_requests.project_id', $project->id)->whereIn('change_requests.id', $changeIds)->get(['req_key', 'kind']) as $row) {
            $changed[(string) $row->req_key] = true;
            $removed[(string) $row->req_key] = ($removed[(string) $row->req_key] ?? true) && $row->kind === 'removed';
        }

        // requirement đã gỡ không cần test case nữa; gõ tay hay change request khác còn đổi nó thì vẫn nhắc
        $needed = array_values(array_diff(array_keys($changed), array_diff(array_keys(array_filter($removed)), $reqIds)));
        $changed = array_keys($changed);
        $cases = TestCase::query()->where('project_id', $project->id)->when($platform, fn ($q) => $q->where('platform', $platform))
            ->with('module:id,prefix')->get(['id', 'tc_id', 'scenario', 'module_id', 'platform', 'req_ids', 'risk_level', 'priority', 'tags', 'is_deprecated']);
        $changedModules = $cases->filter(fn (TestCase $t) => array_intersect($t->req_ids ?? [], $changed) !== [])->pluck('module_id')->unique()->all();
        $changeModules = DB::table('change_requests')->where('project_id', $project->id)->whereIn('id', $changeIds)->whereNotNull('module_id')->pluck('module_id')->all();
        $changedModules = array_values(array_unique([...$changedModules, ...$changeModules]));
        $extra = Module::query()->where('project_id', $project->id)->whereIn('prefix', $modules)->pluck('id')->all();
        $dependent = $changed === [] ? [] : array_values(array_diff($extra, $changedModules));
        $inScope = array_flip([...$changedModules, ...$extra]);

        $trends = TestTrends::for($project);
        $bugs = self::bugs($project);
        $minutes = self::minutes($project);
        [$picked, $skipped, $personal, $excluded] = [[], [], [], []];
        $candidates = [];

        foreach ($cases as $t) {
            if (! isset($inScope[$t->module_id])) {
                continue;
            }

            $module = (string) $t->module?->prefix;
            $tags = array_map(strtolower(...), $t->tags ?? []); // @smoke hay @Smoke đều là smoke
            $unit = $module.'|'.$t->platform->value;

            if ($t->is_deprecated) {
                $excluded[] = ['tc' => $t->tc_id, 'why' => 'deprecated'];

                continue;
            }

            $isDependent = in_array($t->module_id, $dependent, true);

            if ($isDependent && array_intersect(['@smoke', '@criticalpath'], $tags) === []) {
                $excluded[] = ['tc' => $t->tc_id, 'why' => 'dependent'];

                continue;
            }

            [$score, $why, $tier] = [0, [], 2];
            $direct = array_values(array_intersect($t->req_ids ?? [], $changed));
            sort($direct);

            if ($direct !== []) {
                [$score, $tier] = [$score + 40, 0];
                $why[] = ['req', implode(', ', $direct)];
            } elseif ($isDependent) {
                $why[] = ['dependent'];
            } elseif ($changed !== []) {
                $score += 10;
                $why[] = ['same_module'];
            }

            $risk = $t->risk_level?->value;
            $score += self::LEVEL[$risk] ?? 8;
            $why[] = ['risk', $risk ?? '-', self::LEVEL[$risk] ?? 8];
            $priority = $t->priority?->value;
            $score += self::PRIORITY[$priority] ?? 5;
            $why[] = ['priority', $priority ?? '-', self::PRIORITY[$priority] ?? 5];

            if (in_array('@smoke', $tags, true)) {
                [$score, $tier] = [$score + 10, min($tier, 1)];
                $why[] = ['smoke'];
            }

            if (in_array('@criticalpath', $tags, true)) {
                $score += 10;
                $why[] = ['critical_path'];
            }

            $trend = $trends[$t->id] ?? null;

            if ($trend === null) {
                $score += 10;
                $why[] = ['never_run'];
            } elseif ($trend['kind'] === 'new_fail') {
                [$score, $tier] = [$score + 20, 0];
                $why[] = ['new_fail'];
            } elseif ($trend['kind'] === 'flip') {
                $score += 10;
                $why[] = ['flip'];
            } elseif ($trend['last'] === 'blocked') {
                $score += 8;
                $why[] = ['blocked'];
            }

            $bug = $bugs[$t->id] ?? null;

            if ($bug === 'fixed') {
                [$score, $tier] = [$score + 25, 0];
                $why[] = ['fixed_pending'];
            } elseif ($bug === 'open' && $trend !== null && $trend['last'] === 'fail') {
                [$score, $tier] = [$score - 15, 2];
                $why[] = ['open_bug'];
            }

            $item = [
                'id' => $t->id, 'tc' => $t->tc_id, 'scenario' => $t->scenario, 'module' => $module, 'platform' => $t->platform->value,
                'score' => $score, 'tier' => $tier, 'why' => $why, 'minutes' => $minutes[$unit] ?? self::DEFAULT_MINUTES,
                'estimated' => isset($minutes[$unit]), 'reqs' => $t->req_ids ?? [], 'last' => $trend['last'] ?? null,
            ];

            if (in_array('@personalonly', $tags, true)) {
                $personal[] = $item;
            } else {
                $candidates[] = $item;
            }
        }

        // nhóm trước, điểm cao trước, hoà thì theo TC ID
        usort($candidates, fn (array $a, array $b) => [$a['tier'], -$a['score']] <=> [$b['tier'], -$b['score']] ?: strnatcmp($a['tc'], $b['tc']));
        $used = 0.0;

        foreach ($candidates as $c) {
            if ($budget === null || $c['tier'] === 0 || $used + $c['minutes'] <= $budget) {
                $picked[] = $c;
                $used += $c['minutes'];
            } else {
                $skipped[] = $c;
            }
        }

        $covered = array_unique(array_merge([], ...array_column($picked, 'reqs')));
        $reqs = fn (Collection $of): array => array_unique(array_merge([], ...array_values($of->map(fn (TestCase $t): array => $t->req_ids ?? [])->all())));
        // ngừng dùng thì coi như chưa có; có ở nền tảng khác thì không phải là chưa viết test case
        $here = $reqs($cases->where('is_deprecated', false));
        $anywhere = $platform === null ? $here : $reqs(TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->get(['id', 'req_ids']));
        $mustMinutes = array_sum(array_column(array_filter($picked, fn (array $c) => $c['tier'] === 0), 'minutes'));

        return [
            'changed' => $changed, 'budget' => $budget, 'minutes' => round($used, 1), 'must_minutes' => round($mustMinutes, 1),
            'picked' => self::shown($picked), 'skipped' => self::shown($skipped), 'personal' => self::shown($personal), 'excluded' => $excluded,
            'uncovered' => array_values(array_diff($needed, $covered)),
            'no_case' => array_values(array_diff($needed, $anywhere)),
            'other_platform' => array_values(array_diff(array_intersect($needed, $anywhere), $here)),
            'dependent' => Module::query()->whereIn('id', $dependent)->pluck('prefix')->all(),
            'estimates' => array_map(fn (float $m): float => round($m, 2), $minutes),
        ];
    }

    /**
     * Số phút để hiện: làm tròn sau khi đã cộng đủ.
     *
     * @param  list<Pick>  $picks
     * @return list<Pick>
     */
    private static function shown(array $picks): array
    {
        return array_map(fn (array $p): array => [...$p, 'minutes' => round($p['minutes'], 2)], $picks);
    }

    /**
     * Bug còn mở của từng test case: fixed = đã sửa chờ retest (đang ở cột Testing hoặc đã ghi kết luận fixed), open = chưa sửa.
     *
     * @return array<int, string>
     */
    private static function bugs(Project $project): array
    {
        $closed = Statuses::for($project)->closedKeys();
        $out = [];

        foreach (DB::table('bug_details')->join('work_items', 'work_items.id', '=', 'bug_details.work_item_id')->where('work_items.project_id', $project->id)
            ->whereNull('work_items.deleted_at')->whereNotIn('work_items.status', $closed)->whereNotNull('bug_details.test_case_id')
            ->get(['bug_details.test_case_id', 'work_items.status', 'bug_details.resolution']) as $b) {
            $fixed = $b->status === WorkItemStatus::Testing->value || $b->resolution === 'fixed';
            $id = (int) $b->test_case_id;
            $out[$id] = $fixed || ($out[$id] ?? null) === 'fixed' ? 'fixed' : 'open';
        }

        return $out;
    }

    /**
     * Phút / test case trung bình của các lần chạy trước, theo module × nền tảng: thời gian đo của từng test case nếu có,
     * không thì giờ bắt đầu và kết thúc của lần chạy chia số test case.
     *
     * @return array<string, float> giữ đủ số lẻ: test API chỉ vài giây, làm tròn 0,1 phút trước khi cộng thì thành 0 và quỹ thời gian mất tác dụng
     */
    private static function minutes(Project $project): array
    {
        $rates = $measured = [];
        // một lần đọc cho mọi lần chạy; hỏi riêng từng lần chạy thì dự án chạy nhiều càng lâu càng chậm
        $units = DB::table('test_results')->join('test_runs', 'test_runs.id', '=', 'test_results.test_run_id')->join('test_cases', 'test_cases.id', '=', 'test_results.test_case_id')
            ->where('test_runs.project_id', $project->id)->whereNull('test_runs.deleted_at')->groupBy('test_runs.id', 'test_cases.module_id', 'test_cases.platform')->orderBy('test_runs.id')
            ->selectRaw('test_runs.id, min(test_runs.started_at) as started_at, min(test_runs.finished_at) as finished_at, test_cases.module_id, test_cases.platform, count(test_results.result) as judged, count(test_results.duration_seconds) as timed, sum(test_results.duration_seconds) as seconds')->get();
        $prefixes = DB::table('modules')->where('project_id', $project->id)->pluck('prefix', 'id');

        foreach ($units->groupBy('id') as $own) {
            $run = $own->first();
            $judged = (int) $own->sum('judged');
            $span = $run->started_at === null || $run->finished_at === null ? 0 : (strtotime((string) $run->finished_at) - strtotime((string) $run->started_at)) / 60;

            foreach ($own as $u) {
                $unit = ($prefixes[$u->module_id] ?? '').'|'.$u->platform;
                $measured[$unit] = [($measured[$unit][0] ?? 0) + (int) $u->seconds, ($measured[$unit][1] ?? 0) + (int) $u->timed];

                if ($span > 0 && (int) $u->judged > 0) {
                    $rates[$unit][] = $span / $judged;
                }
            }
        }

        $minutes = array_map(fn (array $v): float => array_sum($v) / count($v), $rates);

        // thời gian đo được của từng test case (đồng hồ khi chấm trên web, hoặc agent gửi) đáng tin hơn giờ đầu - cuối của cả lần chạy
        foreach ($measured as $unit => [$seconds, $timed]) {
            if ($timed > 0) {
                $minutes[$unit] = $seconds / $timed / 60;
            }
        }

        return $minutes;
    }
}
