<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\RunEnvironment;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Danh sách môi trường, thiết bị của dự án: người tạo được lần chạy thì sửa được danh sách */
class RunEnvironmentController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $data = $request->validate([
            'kind' => ['required', Rule::in(RunEnvironment::KINDS)],
            'name' => ['required', 'string', 'max:120', function (string $attribute, mixed $value, Closure $fail) use ($request, $project): void {
                // so ở PHP: MySQL coi "Máy thật" và "May that" là một
                $name = mb_strtolower(trim((string) $value));
                $same = RunEnvironment::query()->where('project_id', $project->id)->where('kind', (string) $request->string('kind'))->pluck('name')
                    ->contains(fn (string $n): bool => mb_strtolower($n) === $name);
                $same && $fail(__('runs.config_exists', ['name' => trim((string) $value)]));
            }],
        ], [], ['name' => __('runs.config_name')]);

        RunEnvironment::create([...$data, 'name' => trim($data['name']), 'project_id' => $project->id,
            'position' => (int) RunEnvironment::query()->where('project_id', $project->id)->max('position') + 1]);
        activity('project')->causedBy($request->user())->performedOn($project)->event('environment_added')
            ->withProperties(['kind' => $data['kind'], 'name' => trim($data['name'])])->log('environment_added');

        return back();
    }

    public function destroy(Request $request, Project $project, RunEnvironment $environment): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        abort_unless($environment->project_id === $project->id, 404);
        // chỉ là gợi ý để chọn nhanh: lần chạy đã tạo vẫn giữ chữ của nó
        $environment->delete();
        activity('project')->causedBy($request->user())->performedOn($project)->event('environment_removed')
            ->withProperties(['kind' => $environment->kind, 'name' => $environment->name])->log('environment_removed');

        return back();
    }
}
