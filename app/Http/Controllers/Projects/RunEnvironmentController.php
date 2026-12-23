<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\RunEnvironment;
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
            'name' => ['required', 'string', 'max:120', Rule::unique('run_environments', 'name')->where('project_id', $project->id)->where('kind', $request->string('kind'))],
        ], ['name.unique' => __('runs.config_exists', ['name' => trim($request->string('name'))])], ['name' => __('runs.config_name')]);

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
