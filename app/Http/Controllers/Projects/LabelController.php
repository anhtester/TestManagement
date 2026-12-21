<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Label;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Nhãn ticket của project: người có quyền quản lý module (docs/PLAN.md mục 9.1). */
class LabelController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        $label = Label::create([...$this->validated($request, $project), 'project_id' => $project->id]);
        $this->log($request, $project, 'label_created', ['label' => $label->name]);

        return back();
    }

    public function update(Request $request, Project $project, Label $label): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        abort_unless($label->project_id === $project->id, 404);
        $old = $label->name;
        $label->update($this->validated($request, $project, $label));
        $this->log($request, $project, 'label_updated', ['label' => $label->name], ['label' => $old]);

        return back();
    }

    public function destroy(Request $request, Project $project, Label $label): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        abort_unless($label->project_id === $project->id, 404);
        $label->delete();
        $this->log($request, $project, 'label_deleted', ['label' => null], ['label' => $label->name]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Project $project, ?Label $label = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('labels', 'name')->where('project_id', $project->id)->ignore($label?->id)],
            'color' => ['required', 'string', 'regex:/^('.implode('|', Label::COLORS).'|#[0-9A-Fa-f]{6})$/D'],
        ]);

        return [...$data, 'color' => str_starts_with($data['color'], '#') ? strtoupper($data['color']) : $data['color']];
    }

    /**
     * @param  array<string, string|null>  $new
     * @param  array<string, string>  $old
     */
    private function log(Request $request, Project $project, string $event, array $new, array $old = []): void
    {
        activity('project')->causedBy($request->user())->performedOn($project)->event($event)
            ->withChanges(array_filter(['attributes' => $new, 'old' => $old]))->log($event);
    }
}
