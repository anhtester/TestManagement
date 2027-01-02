<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\RunEnvironment;
use App\Models\Runner;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Runners\JobService;
use App\Support\MobileDevice;
use App\TestRuns\TestRunService;
use App\WorkItems\TicketText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Chạy ngay từ trang Test case hoặc Bộ test: tạo lần chạy và giao cho AI trong một lần bấm (người dùng yêu cầu 26-12-2026).
 * Nhiều nền tảng, nhiều môi trường thì mỗi tổ hợp một lần chạy riêng; các job xếp hàng trên runner.
 */
class QuickRunController extends Controller
{
    public function options(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manageRuns', $project);
        $user = $request->user();
        $saved = RunEnvironment::query()->where('project_id', $project->id)->where('kind', 'environment')->orderBy('position')->orderBy('id')->pluck('name');
        $recent = TestRun::query()->where('project_id', $project->id)->whereNotNull('environment')->latest('id')->limit(30)->pluck('environment')->unique()->take(5);

        return response()->json([
            ...JobController::choices($user, $project),
            ...($user->can('runJobs', $project) ? [] : ['runners' => []]),
            'can_run_jobs' => $user->can('runJobs', $project),
            'environments' => $saved->concat($recent)->unique()->values(),
        ]);
    }

    public function store(Request $request, Project $project, TestRunService $runs, JobService $jobs): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $ai = $request->boolean('ai');

        if ($ai) {
            $this->authorize('runJobs', $project);
        }

        $data = $request->validate([
            'test_cases' => ['required_without:suite', 'nullable', 'array', 'list', 'min:1', 'max:'.TestRunService::MAX_CASES], 'test_cases.*' => ['string', 'max:60'],
            'suite' => ['nullable', 'integer'],
            'environments' => ['nullable', 'array', 'list', 'max:'.TestRunService::MAX_RUNS], 'environments.*' => ['string', 'max:500'],
            ...($ai ? JobService::rules() : []),
        ]);
        $environments = array_values(array_unique($data['environments'] ?? []));
        TicketText::check($request, ['environment' => implode("\n", $environments)]);
        $suite = isset($data['suite']) ? TestSuite::query()->where('project_id', $project->id)->findOrFail((int) $data['suite']) : null;
        $cases = ($suite === null ? TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', array_unique($data['test_cases'])) : $suite->runnable())
            ->where('test_cases.is_deprecated', false)->orderBy('tc_id')->get(['test_cases.id', 'tc_id', 'scenario', 'platform']);

        if ($cases->isEmpty()) {
            throw ValidationException::withMessages(['workflow' => __('jobs.fail.no_picks')]);
        }

        $first = $cases->first();
        $name = $suite->name ?? ($cases->count() === 1 ? "{$first->tc_id} · {$first->scenario}" : __('jobs.run_name', ['count' => $cases->count(), 'first' => $first->tc_id, 'last' => $cases->last()->tc_id]));
        $platforms = $ai ? (array) config("runner.workflows.{$data['workflow']}.platforms") : [];

        if ($ai && $cases->every(fn (TestCase $c): bool => ! in_array($c->platform->value, $platforms, true))) {
            throw ValidationException::withMessages(['workflow' => __('jobs.fail.platform')]);
        }

        // giao không được (runner bị gỡ, thiếu agent…) thì cũng không để lại lần chạy trống
        [$created, $byHand] = DB::transaction(function () use ($runs, $jobs, $project, $request, $name, $cases, $environments, $ai, $data, $platforms): array {
            $created = $runs->createMany($project, $request->user(), ['name' => $name], array_values($cases->map(fn (TestCase $c): int => (int) $c->id)->all()),
                [...array_map(fn (string $e): array => ['environment' => $e], $environments)]);
            // mobile chạy trên thiết bị của máy runner: ghi luôn để biết kết quả thuộc máy nào
            $device = $ai ? (Runner::query()->where('project_id', $project->id)->find((int) $data['runner_id'])->devices[0] ?? null) : null;
            $byHand = [];

            foreach ($ai ? $created : [] as $run) {
                if ($run->platform === Platform::Mobile && $device !== null) {
                    $run->update(['device' => MobileDevice::label($device)]);
                }

                in_array($run->platform->value, $platforms, true) ? $jobs->create($project, $request->user(), $run, $data) : $byHand[] = $run->key();
            }

            return [$created, $byHand];
        });
        $keys = implode(', ', array_map(fn (TestRun $r): string => $r->key(), $created));
        $message = match (true) {
            $ai => __('runs.toast.given', ['count' => count($created) - count($byHand), 'keys' => implode(', ', array_diff(array_map(fn (TestRun $r): string => $r->key(), $created), $byHand))])
                .($byHand === [] ? '' : ' '.__('runs.toast.by_hand', ['keys' => implode(', ', $byHand)])),
            count($created) === 1 => __('runs.toast.created', ['key' => $keys]),
            default => __('runs.toast.created_many', ['count' => count($created), 'keys' => $keys]),
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect("/projects/{$project->code}/".(count($created) > 1 ? 'runs' : "run/{$created[0]->key()}".($cases->count() === 1 ? "?open={$first->tc_id}" : '')));
    }
}
