<?php

namespace App\Reports;

use App\Enums\RiskLevel;
use App\Models\ChangeRequest;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase;
use App\WorkItems\Statuses;
use Illuminate\Support\Facades\DB;

/**
 * Chấm rủi ro release từng module × nền tảng, đúng thang của repo skills (skills-quality-insights/references/scoring.md mục 1, 2):
 * C thay đổi · D lỗi mở · I bất ổn · G khoảng trống thực thi · B tầm ảnh hưởng, mỗi yếu tố 0–3.
 * Khả năng = 1 + (C+D+I+G)/12×4; Tác động = 1 + B/3×4; Điểm = Khả năng × Tác động. Thiếu dữ liệu không phải là an toàn.
 */
class ReleaseRisk
{
    /** Không chọn mốc: tính thay đổi trong chừng này ngày gần đây */
    public const RECENT_DAYS = 90;

    public const WEIGHT = ['critical' => 5, 'major' => 3, 'minor' => 1, 'trivial' => 0.5];

    /** @return list<array<string, mixed>> điểm cao trước */
    public static function build(Project $project, ?Milestone $milestone): array
    {
        $modules = $project->modules()->get()->keyBy('id');
        $trends = TestTrends::for($project);
        $cases = TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->toBase()->get(['id', 'tc_id', 'module_id', 'platform', 'risk_level']);
        $bugs = self::bugs($project);
        $changes = self::changes($project, $milestone);
        $units = [];

        foreach (($milestone->scope ?? []) !== [] ? ($milestone->scope ?? []) : $cases->map(fn ($c) => ['module_id' => (int) $c->module_id, 'platform' => (string) $c->platform]) as $pair) {
            $units["{$pair['module_id']}|{$pair['platform']}"] = $pair;
        }

        $byUnit = $cases->groupBy(fn ($c) => "{$c->module_id}|{$c->platform}");
        $out = [];

        foreach ($units as $key => $unit) {
            /** @var Module|null $module */
            $module = $modules->get($unit['module_id']);

            if ($module === null) {
                continue;
            }

            $own = $byUnit->get($key, collect());
            $total = $own->count();
            $mine = array_values(array_filter($own->map(fn ($c) => $trends[(int) $c->id] ?? null)->all()));
            $fails = count(array_filter($mine, fn (array $t) => $t['last'] === 'fail'));
            $shaky = count(array_filter($mine, fn (array $t) => in_array($t['kind'], ['new_fail', 'flip'], true)));
            $open = array_filter($bugs, fn (array $b) => $b['module_id'] === $module->id && ($b['platform'] === null || $b['platform'] === $unit['platform']));
            $severities = array_count_values(array_map(fn (array $b) => $b['severity'] ?? 'minor', $open));
            $points = array_sum(array_map(fn (string $s, int $n) => (self::WEIGHT[$s] ?? 1) * $n, array_keys($severities), $severities));
            $changed = self::changesOn($changes, $module, $unit['platform']);
            $serious = $own->filter(fn ($c) => in_array($c->risk_level, [RiskLevel::Critical->value, RiskLevel::High->value], true))->count();
            $ran = $total === 0 ? 0.0 : count($mine) / $total * 100;
            $failRate = $mine === [] ? 0.0 : $fails / count($mine) * 100;
            $impact = $total === 0 ? 0.0 : $serious / $total * 100;

            $f = [
                'C' => $changed['removed'] > 0 || $changed['count'] > 5 ? 3 : ($changed['count'] > 2 ? 2 : ($changed['count'] > 0 ? 1 : 0)),
                'D' => isset($severities['critical']) || $points > 6 ? 3 : ($points > 2 ? 2 : ($points > 0 ? 1 : 0)),
                'I' => $mine === [] ? 2 : ($failRate >= 20 || $shaky > 0 ? 3 : ($failRate > 5 ? 2 : ($failRate > 0 ? 1 : 0))),
                'G' => max($changed['uncovered'] > 0 ? 2 : 0, $total === 0 || $ran < 30 ? 3 : ($ran < 60 ? 2 : ($ran <= 90 ? 1 : 0))),
                'B' => $total === 0 ? 2 : ($impact >= 75 ? 3 : ($impact >= 50 ? 2 : ($impact >= 25 ? 1 : 0))),
            ];
            $score = round((1 + ($f['C'] + $f['D'] + $f['I'] + $f['G']) / 12 * 4) * (1 + $f['B'] / 3 * 4), 1);
            // còn lỗi Critical, hoặc trong phạm vi mà chưa có test case nào: ít nhất là cao
            $forced = isset($severities['critical']) || $total === 0;
            $out[] = [
                'module' => ['prefix' => $module->prefix, 'name' => $module->name], 'platform' => $unit['platform'], 'factors' => $f, 'score' => $score,
                'level' => $score >= 15 || $forced ? 'high' : ($score >= 8 ? 'medium' : 'low'), 'forced' => $forced && $score < 15, 'no_data' => $mine === [],
                // requirement đã đổi, để người đọc mở đúng cái nào
                'changed' => $changed['items'],
                'facts' => [
                    'changes' => $changed['count'], 'removed' => $changed['removed'], 'uncovered' => $changed['uncovered'], 'bugs' => count($open), 'points' => $points,
                    'critical' => $severities['critical'] ?? 0, 'fail_rate' => round($failRate, 1), 'shaky' => $shaky, 'cases' => $total, 'ran' => round($ran, 1), 'serious' => round($impact, 1),
                ],
            ];
        }

        $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($out, fn (array $a, array $b) => [$rank[$a['level']], -$a['score'], $a['module']['prefix']] <=> [$rank[$b['level']], -$b['score'], $b['module']['prefix']]);

        return $out;
    }

    /** @return list<array{module_id: int|null, platform: string|null, severity: string|null}> */
    private static function bugs(Project $project): array
    {
        return array_values(DB::table('work_items')->leftJoin('bug_details', 'bug_details.work_item_id', '=', 'work_items.id')->leftJoin('test_cases', 'test_cases.id', '=', 'bug_details.test_case_id')
            ->where('work_items.project_id', $project->id)->where('type', 'bug')->whereNotIn('work_items.status', Statuses::for($project)->closedKeys())->whereNull('work_items.deleted_at')
            ->get(['work_items.module_id', 'test_cases.module_id as case_module', 'bug_details.platform', 'severity'])
            ->map(fn ($b) => ['module_id' => ($id = $b->module_id ?? $b->case_module) === null ? null : (int) $id, 'platform' => $b->platform, 'severity' => $b->severity])->all());
    }

    /**
     * Requirement đã đổi trong kỳ: REQ ID => loại thay đổi nặng nhất và nền tảng đang có test case.
     *
     * @return array<string, array{kind: string, module_id: int|null, platforms: list<string>}>
     */
    private static function changes(Project $project, ?Milestone $milestone): array
    {
        $from = $milestone === null ? now()->subDays(self::RECENT_DAYS) : $milestone->starts_on;
        $rows = DB::table('change_request_requirements')->join('change_requests', 'change_requests.id', '=', 'change_request_id')
            ->whereIn('change_requests.id', ChangeRequest::query()->where('project_id', $project->id)->select('id'))
            ->when($from, fn ($q, $day) => $q->where(fn ($w) => $w->whereNull('changed_on')->orWhere('changed_on', '>=', $day->format('Y-m-d'))))
            ->get(['req_key', 'kind']);
        $covering = DB::table('requirements')->leftJoin('requirement_test_case', 'requirement_id', '=', 'requirements.id')
            ->leftJoin('test_cases', fn ($j) => $j->on('test_cases.id', '=', 'test_case_id')->where('is_deprecated', false)->whereNull('test_cases.deleted_at'))
            ->where('requirements.project_id', $project->id)->whereIn('req_id', $rows->pluck('req_key')->unique())->get(['req_id', 'requirements.module_id', 'test_cases.platform'])->groupBy('req_id');
        $out = [];

        foreach ($rows as $row) {
            $found = $covering->get($row->req_key, collect());
            $kind = ($out[$row->req_key]['kind'] ?? '') === 'removed' ? 'removed' : (string) $row->kind;
            $out[$row->req_key] = ['kind' => $kind, 'module_id' => $found->isEmpty() ? null : (int) $found->first()->module_id, 'platforms' => array_values($found->pluck('platform')->filter()->unique()->all())];
        }

        return $out;
    }

    /**
     * Thay đổi áp lên một nền tảng: REQ có test case ở đó; REQ chưa có test case ở đâu thì tính cho mọi nền tảng của module.
     *
     * @param  array<string, array{kind: string, module_id: int|null, platforms: list<string>}>  $changes
     * @return array{count: int, removed: int, uncovered: int, items: list<array{key: string, kind: string, uncovered: bool}>}
     */
    private static function changesOn(array $changes, Module $module, string $platform): array
    {
        $own = array_filter($changes, fn (array $c) => $c['module_id'] === $module->id && ($c['platforms'] === [] || in_array($platform, $c['platforms'], true)));

        return [
            'count' => count($own), 'removed' => count(array_filter($own, fn (array $c) => $c['kind'] === 'removed')),
            'uncovered' => count(array_filter($own, fn (array $c) => $c['platforms'] === [] && $c['kind'] !== 'removed')),
            'items' => array_map(fn (string $key, array $c) => ['key' => $key, 'kind' => $c['kind'], 'uncovered' => $c['platforms'] === [] && $c['kind'] !== 'removed'], array_map(strval(...), array_keys($own)), $own),
        ];
    }
}
