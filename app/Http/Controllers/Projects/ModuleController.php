<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Module có đúng một prefix, duy nhất trong project (hợp đồng repo skills). Prefix không đổi khi đã có REQ / TC. */
class ModuleController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        $this->uppercasePrefix($request);

        $project->modules()->create($request->validate([
            'prefix' => ['required', 'string', 'max:30', 'regex:/^[A-Z][A-Z0-9]*$/', Rule::unique('modules')->where('project_id', $project->id)],
            'name' => ['required', 'string', 'max:255'],
            'folder' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.module_saved')]);

        return back();
    }

    public function update(Request $request, Project $project, Module $module): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        abort_unless($module->project_id === $project->id, 404);
        $this->uppercasePrefix($request);

        $hasData = Requirement::withTrashed()->where('module_id', $module->id)->exists()
            || TestCase::withTrashed()->where('module_id', $module->id)->exists();
        $data = $request->validate([
            'prefix' => ['required', 'string', 'max:30', 'regex:/^[A-Z][A-Z0-9]*$/', Rule::unique('modules')->where('project_id', $project->id)->ignore($module->id)],
            'name' => ['required', 'string', 'max:255'],
            'folder' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        // prefix nằm trong REQ ID / TC ID đã cấp: có dữ liệu thì không đổi được
        if ($hasData && $data['prefix'] !== $module->prefix) {
            return back()->withErrors(['prefix' => __('projects.prefix_locked')]);
        }

        $module->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.module_saved')]);

        return back();
    }

    /** Ô nhập hiện chữ in hoa dù người dùng gõ chữ thường */
    private function uppercasePrefix(Request $request): void
    {
        $request->merge(['prefix' => Str::upper(trim((string) $request->string('prefix')))]);
    }
}
