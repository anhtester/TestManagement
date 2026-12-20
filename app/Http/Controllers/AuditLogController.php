<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Projects\ProjectController;
use App\Models\AuditLog;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Xem audit log (chỉ đọc — không có route sửa / xoá). Toàn hệ thống: Admin. Theo project: PM (quyền audit.view).
 */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->is_admin, 403);

        return $this->render($request, AuditLog::query(), null);
    }

    public function project(Request $request, Project $project): Response
    {
        $this->authorize('viewAudit', $project);

        $query = AuditLog::query()->where(function (Builder $q) use ($project) {
            $q->where(fn ($w) => $w->where('subject_type', Project::class)->where('subject_id', $project->id))
                ->orWhere(fn ($w) => $w->where('subject_type', Module::class)->whereIn('subject_id', Module::withTrashed()->where('project_id', $project->id)->select('id')))
                ->orWhere(fn ($w) => $w->where('subject_type', Requirement::class)->whereIn('subject_id', Requirement::withTrashed()->where('project_id', $project->id)->select('id')))
                ->orWhere(fn ($w) => $w->where('subject_type', TestCase::class)->whereIn('subject_id', TestCase::withTrashed()->where('project_id', $project->id)->select('id')))
                ->orWhere(fn ($w) => $w->where('subject_type', WorkItem::class)->whereIn('subject_id', WorkItem::withTrashed()->where('project_id', $project->id)->select('id')));
        });

        return $this->render($request, $query, $project);
    }

    /** @param  Builder<AuditLog>  $query */
    private function render(Request $request, Builder $query, ?Project $project): Response
    {
        $filters = $request->validate([
            'log' => ['nullable', 'string', 'max:30'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $logs = $query->with('causer')
            ->when($filters['log'] ?? null, fn ($q, $log) => $q->where('log_name', $log))
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('event', 'like', "%{$s}%")->orWhere('properties', 'like', "%{$s}%")))
            ->latest('id')->paginate(50)->withQueryString();

        return Inertia::render('audit/index', [
            'project' => $project ? ProjectController::projectProps($project) : null,
            'can' => $project ? ProjectController::abilities($request->user(), $project) : null,
            'filters' => ['log' => $filters['log'] ?? '', 'q' => $filters['q'] ?? ''],
            'logNames' => ['auth', 'user', 'project', 'module', 'member', 'requirement', 'test_case', 'work_item', 'trash'],
            'logs' => $logs->through(fn (AuditLog $l) => [
                'id' => $l->id,
                'log' => $l->log_name,
                'event' => $l->event ?? $l->description,
                'subject' => class_basename((string) $l->subject_type),
                'subject_id' => $l->subject_id,
                'causer' => $l->causer instanceof User ? ['name' => $l->causer->name, 'email' => $l->causer->email] : null,
                'changes' => $l->attribute_changes ?? null,
                'properties' => $l->properties->except(['user_agent'])->all(),
                'user_agent' => $l->properties->get('user_agent'),
                'created_at' => $l->created_at?->toIso8601String(),
            ]),
        ]);
    }
}
