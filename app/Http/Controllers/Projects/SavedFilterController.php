<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Queries\WorkItemQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Bộ lọc ticket đã lưu: riêng từng người, ai xem được dự án thì lưu được. */
class SavedFilterController extends Controller
{
    private const LIMIT = 30;

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('view', $project);
        $name = $request->validate(['name' => ['required', 'string', 'max:60']])['name'];
        $rules = WorkItemQuery::rules($project);
        $filters = array_filter(
            array_map(strval(...), array_intersect_key(Validator::make((array) $request->input('filters'), $rules)->validate(), $rules)),
            fn (string $value) => $value !== '',
        );

        if ($filters === []) {
            throw ValidationException::withMessages(['name' => __('tickets.saved.nothing')]);
        }

        $mine = SavedFilter::query()->where(['project_id' => $project->id, 'user_id' => $request->user()->id])->get();
        // so tên trong PHP: MySQL coi "Gấp" và "Gap" là một, sẽ ghi đè nhầm
        $same = $mine->first(fn (SavedFilter $f) => mb_strtolower($f->name) === mb_strtolower($name));

        if ($same === null && $mine->count() >= self::LIMIT) {
            throw ValidationException::withMessages(['name' => __('tickets.saved.limit', ['count' => self::LIMIT])]);
        }

        ($same ?? new SavedFilter(['project_id' => $project->id, 'user_id' => $request->user()->id]))->fill(['name' => $name, 'filters' => $filters])->save();

        return back();
    }

    public function destroy(Request $request, Project $project, int $filter): RedirectResponse
    {
        $this->authorize('view', $project);
        SavedFilter::query()->where(['project_id' => $project->id, 'user_id' => $request->user()->id])->findOrFail($filter)->delete();

        return back();
    }
}
