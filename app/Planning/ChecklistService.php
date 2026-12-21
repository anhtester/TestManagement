<?php

namespace App\Planning;

use App\Enums\Priority;
use App\Enums\TestOutcome;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistResult;
use App\Models\ChecklistRun;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\User;
use App\Queries\LatestResults;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tạo checklist, rà từng mục, tính trạng thái hiện tại của mục (docs/PLAN.md mục 4, hạng mục 5). Luật gộp kết quả theo
 * skills-rbt-manual-testing/references/mode_checklist.md. Quyền kiểm ở nơi gọi.
 */
class ChecklistService
{
    public const MAX_ITEMS = 200;

    /** @var array<string, string> loại => phần tên trong mã CL-… */
    private const CODE = ['smoke' => 'smoke', 'post_hotfix' => 'post-hotfix', 'regression' => 'regression', 'release' => 'release'];

    /**
     * @param  array<string, mixed>  $data  type, platform, module_id, title, scope
     * @param  list<int>  $caseIds  mỗi test case thành một mục
     * @param  list<string>  $lines  mục gõ tay: "việc | kết quả kỳ vọng"
     */
    public function create(Project $project, User $user, array $data, array $caseIds, array $lines): Checklist
    {
        $cases = TestCase::query()->where('project_id', $project->id)->where('platform', $data['platform'])->whereIn('id', $caseIds)->with('module')->get()
            ->sortBy(fn (TestCase $c) => [$c->module->prefix, strlen($c->tc_id), $c->tc_id])->values();

        if ($cases->count() !== count(array_unique($caseIds))) {
            throw ValidationException::withMessages(['test_cases' => __('runs.error.cases')]);
        }

        $items = [
            ...$cases->map(fn (TestCase $c) => [
                'group_name' => $c->group_name ?? $c->module->name, 'title' => (string) $c->scenario, 'expected' => $c->getAttribute('expected_result'),
                'priority' => match ($c->priority) {
                    Priority::Critical, Priority::High => 'P1', Priority::Low => 'P3', default => 'P2'
                },
                'module_prefix' => $c->module->prefix, 'req_ids' => $c->req_ids ?? [], 'tc_ids' => [$c->tc_id],
            ])->all(),
            ...array_map(function (string $line): array {
                [$title, $expected] = array_pad(array_map(trim(...), explode('|', $line, 2)), 2, null);

                return ['group_name' => __('checklists.extra_group'), 'title' => $title, 'expected' => $expected ?: null, 'priority' => 'P2', 'module_prefix' => null, 'req_ids' => [], 'tc_ids' => []];
            }, array_values(array_filter($lines, fn (string $l) => trim($l, " |\t") !== ''))),
        ];

        if ($items === []) {
            throw ValidationException::withMessages(['test_cases' => __('checklists.error.empty')]);
        }

        if (count($items) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['test_cases' => __('checklists.error.too_many', ['max' => self::MAX_ITEMS])]);
        }

        return DB::transaction(function () use ($project, $user, $data, $items): Checklist {
            DB::table('projects')->where('id', $project->id)->lockForUpdate()->value('id');
            $checklist = new Checklist([
                ...array_intersect_key($data, array_flip(['type', 'platform', 'module_id', 'title', 'scope'])),
                'project_id' => $project->id, 'code' => $this->code($project, $data),
            ]);
            $checklist->forceFill(['created_by' => $user->id])->save();
            $this->saveItems($checklist, $items);

            return $checklist;
        });
    }

    /** @param  list<array<string, mixed>>  $items  có thể kèm no; thiếu thì đánh số theo thứ tự */
    public function saveItems(Checklist $checklist, array $items): void
    {
        $checklist->items()->delete();

        foreach ($items as $i => $item) {
            $checklist->items()->create([...$item, 'no' => $item['no'] ?? $i + 1]);
        }
    }

    /**
     * CL-smoke_20261222; trong ngày đã có thì thêm -2, -3. Mã dùng rồi không cấp lại, kể cả khi nằm trong thùng rác.
     *
     * @param  array<string, mixed>  $data
     */
    private function code(Project $project, array $data): string
    {
        $base = 'CL-'.self::CODE[$data['type']].'_'.now((string) config('app.local_timezone'))->format('Ymd');
        $taken = Checklist::withTrashed()->where('project_id', $project->id)->where('platform', $data['platform'])
            ->where('module_id', $data['module_id'] ?? null)->pluck('code')->flip();

        for ($code = $base, $n = 2; $taken->has($code); $n++) {
            $code = "{$base}-{$n}";
        }

        return $code;
    }

    /**
     * Trạng thái hiện tại của từng mục: kết quả rà gần nhất của chính checklist; chưa rà thì mượn từ test case liên quan
     * (mức xấu nhất; còn test case chưa chạy thì để trống, trừ khi đã có Fail hoặc Blocked).
     *
     * @param  iterable<Checklist>  $checklists  đã nạp items
     * @return array<int, array{result: string, from: string, run: int|null}> theo id mục; không có là chưa rà
     */
    public function states(Project $project, iterable $checklists): array
    {
        $items = collect($checklists)->flatMap(fn (Checklist $c) => $c->items);
        $states = [];
        $rows = ChecklistResult::query()->join('checklist_runs', 'checklist_runs.id', '=', 'checklist_results.checklist_run_id')
            ->whereIn('checklist_item_id', $items->pluck('id'))->orderBy('checklist_runs.started_at')->orderBy('checklist_runs.id')->toBase()
            ->get(['checklist_item_id', 'result', 'checklist_run_id']);

        foreach ($rows as $row) {
            $states[(int) $row->checklist_item_id] = ['result' => (string) $row->result, 'from' => 'checklist', 'run' => (int) $row->checklist_run_id];
        }

        $keys = $items->reject(fn (ChecklistItem $i) => isset($states[$i->id]))->flatMap(fn (ChecklistItem $i) => $i->tc_ids ?? [])->unique()->values()->all();
        $ids = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', $keys)->pluck('id', 'tc_id');
        $latest = LatestResults::for($project, array_values($ids->map(fn ($id): int => (int) $id)->all()), skipSkipped: true);

        foreach ($items as $item) {
            if (isset($states[$item->id]) || ($item->tc_ids ?? []) === []) {
                continue;
            }

            $found = array_map(fn (string $key) => $latest->get((int) ($ids[$key] ?? 0)), $item->tc_ids);
            $results = array_map(fn ($r) => $r?->result, $found);

            foreach (['fail', 'blocked', null, 'skipped', 'pass'] as $kind) {
                $at = array_search($kind, $results, true);

                if ($at !== false) {
                    // một test case chưa chạy: chưa đủ bằng chứng để nói mục đạt
                    if ($kind !== null) {
                        $states[$item->id] = ['result' => $kind, 'from' => 'test_case', 'run' => $found[$at]?->run_number];
                    }

                    break;
                }
            }
        }

        return $states;
    }

    /** @param  array<string, mixed>  $data  environment, build, milestone_id */
    public function start(Checklist $checklist, User $user, array $data): ChecklistRun
    {
        $run = $checklist->runs()->create([...array_intersect_key($data, array_flip(['environment', 'build', 'milestone_id'])), 'started_at' => now(), 'created_by' => $user->id]);
        $this->log($checklist, $user, 'checklist_started', array_filter(['build' => $run->build, 'environment' => $run->environment]));

        return $run;
    }

    /** Chấm một mục; result null: bỏ kết quả */
    public function record(ChecklistRun $run, ChecklistItem $item, User $user, ?TestOutcome $result, ?string $note): void
    {
        if ($run->status === 'done') {
            throw ValidationException::withMessages(['result' => __('checklists.error.closed')]);
        }

        if ($result === null) {
            $run->results()->where('checklist_item_id', $item->id)->delete();

            return;
        }

        $run->results()->updateOrCreate(['checklist_item_id' => $item->id], ['result' => $result, 'note' => $note, 'executed_by' => $user->id, 'executed_at' => now()]);
    }

    public function finish(ChecklistRun $run, User $user): void
    {
        $run->update(['status' => 'done', 'finished_at' => now()]);
        $counts = $run->results()->toBase()->selectRaw('result, count(*) as total')->groupBy('result')->pluck('total', 'result')->map(fn ($n) => (int) $n)->all();
        $this->log($run->checklist, $user, 'checklist_finished', $counts);
    }

    /** @param  array<string, mixed>  $new */
    private function log(Checklist $checklist, User $user, string $event, array $new): void
    {
        activity('checklist')->causedBy($user)->performedOn($checklist)->event($event)->withChanges(['attributes' => $new])->log($event);
    }
}
