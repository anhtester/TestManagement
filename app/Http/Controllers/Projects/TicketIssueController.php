<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Integrations\IssueSync;
use App\Models\IssueLink;
use App\Models\IssueTracker;
use App\Models\Project;
use App\Models\WorkItem;
use App\WorkItems\WorkItemAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Issue bên ngoài của một ticket: tạo mới, nối issue có sẵn, đồng bộ lại, gỡ. Ai sửa được ticket thì làm được. */
class TicketIssueController extends Controller
{
    public function __construct(private IssueSync $sync) {}

    /** Có reference: nối issue có sẵn; không có: tạo issue mới */
    public function store(Request $request, Project $project, int $number): RedirectResponse
    {
        $item = $this->item($request, $project, $number);
        $data = $request->validate(['provider' => ['required', Rule::in(IssueTracker::PROVIDERS)], 'reference' => ['nullable', 'string', 'max:500']]);
        $tracker = IssueTracker::query()->where('project_id', $project->id)->where('provider', $data['provider'])->where('is_active', true)->firstOrFail()->setRelation('project', $project);
        $reference = trim((string) ($data['reference'] ?? ''));
        $link = $reference === '' ? $this->sync->push($tracker, $item, $request->user()) : $this->sync->link($tracker, $item, $reference, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __($reference === '' ? 'integrations.pushed' : 'integrations.linked', ['name' => $tracker->name(), 'key' => $link->external_key])]);

        return back();
    }

    public function sync(Request $request, Project $project, int $number, IssueLink $link): RedirectResponse
    {
        $item = $this->item($request, $project, $number);
        abort_unless($link->work_item_id === $item->id, 404);
        $this->sync->retry($link, $item, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.link_synced', ['key' => $link->external_key])]);

        return back();
    }

    public function destroy(Request $request, Project $project, int $number, IssueLink $link): RedirectResponse
    {
        $item = $this->item($request, $project, $number);
        abort_unless($link->work_item_id === $item->id, 404);
        $this->sync->unlink($link, $item, $request->user());

        return back();
    }

    private function item(Request $request, Project $project, int $number): WorkItem
    {
        $this->authorize('view', $project);
        $item = WorkItem::query()->where('project_id', $project->id)->where('number', $number)->firstOrFail()->setRelation('project', $project);
        abort_unless((new WorkItemAccess($request->user(), $project))->edit($item), 403);

        return $item;
    }
}
