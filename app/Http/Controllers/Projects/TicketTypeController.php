<?php

namespace App\Http\Controllers\Projects;

use App\Enums\WorkItemStatus;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\TicketType;
use App\WorkItems\TicketTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Loại ticket dự án tự thêm (người dùng yêu cầu 25-12-2026, theo Jira). Người có quyền quản lý module, như nhãn và cột Kanban. */
class TicketTypeController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        $types = TicketTypes::for($project);

        if ($types->all->count() >= TicketTypes::MAX) {
            throw ValidationException::withMessages(['name' => __('tickets.type_error.max', ['max' => TicketTypes::MAX])]);
        }

        $types->add($this->validated($request, $types), $request->user());

        return back();
    }

    public function update(Request $request, Project $project, TicketType $type): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        abort_unless($type->project_id === $project->id, 404);
        $old = $type->name;
        $type->update($this->validated($request, TicketTypes::for($project), $type));

        if ($type->wasChanged()) {
            TicketTypes::log($request->user(), $project, 'type_updated', ['type' => $type->name], ['type' => $old]);
        }

        return back();
    }

    /** Xoá loại: ticket của loại này (kể cả trong thùng rác) thành Task */
    public function destroy(Request $request, Project $project, TicketType $type): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        abort_unless($type->project_id === $project->id, 404);

        $count = DB::transaction(function () use ($project, $type): int {
            $count = DB::table('work_items')->where('project_id', $project->id)->where('custom_type', $type->key)->update(['custom_type' => null]);
            $type->delete();
            // bộ lọc đã lưu theo loại này: bỏ điều kiện đó, giữ các điều kiện khác
            SavedFilter::query()->where('project_id', $project->id)->get()->filter(fn (SavedFilter $f) => ($f->filters['type'] ?? null) === $type->key)
                ->each(fn (SavedFilter $f) => ($left = array_diff_key($f->filters, ['type' => 1])) === [] ? $f->delete() : $f->update(['filters' => $left]));

            return $count;
        });
        TicketTypes::log($request->user(), $project, 'type_deleted', ['tickets' => $count], ['type' => $type->name]);

        return back();
    }

    /** @return array{name: string, description: string|null, icon: string, color: string} */
    private function validated(Request $request, TicketTypes $types, ?TicketType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', fn (string $attribute, mixed $value, \Closure $fail) => preg_match('/[\p{L}\p{N}]/u', (string) $value) || $fail(__('tickets.type_error.name'))],
            'description' => ['nullable', 'string', 'max:200'],
            'icon' => ['required', Rule::in(TicketType::ICONS)],
            'color' => ['required', 'string', 'regex:/^('.implode('|', WorkItemStatus::COLORS).'|#[0-9A-Fa-f]{6})$/D'],
        ], [], ['name' => __('tickets.type_name'), 'description' => __('audit.field.description'), 'icon' => 'Icon', 'color' => __('tickets.label_color')]);
        $name = trim((string) $data['name']);
        $taken = $types->resolve($name);

        // trùng cả tên gọi khác của loại sẵn có ("Công việc" là Task): để nguyên thì đồng bộ không biết khớp vào đâu
        if ($taken !== null && $taken !== $type?->key) {
            throw ValidationException::withMessages(['name' => __('tickets.type_error.taken', ['name' => $types->label($taken)])]);
        }

        $color = (string) $data['color'];

        return ['name' => $name, 'description' => trim((string) ($data['description'] ?? '')) ?: null, 'icon' => (string) $data['icon'], 'color' => str_starts_with($color, '#') ? strtoupper($color) : $color];
    }
}
