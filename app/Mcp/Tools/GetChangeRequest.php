<?php

namespace App\Mcp\Tools;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestCase;
use App\Models\ChangeRequestRequirement;
use App\Models\Requirement;
use App\Models\TestCase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_change_request')]
#[Description('Change requests and their impact. Without code: the latest change requests with how many test case tasks are still open. With code: the changed requirements (added, changed, removed) and the work on each test case (review, deprecate, create) with its status (open, done, skipped) and whether it already looks done. To add one, send the impact_*.md file with tm_push_files. Pick the regression tests with tm_get_report kind=select_tests.')]
#[IsReadOnly]
class GetChangeRequest extends TmTool
{
    protected const PERMISSIONS = ['requirement.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->description('Change request code, for example CR-012.'),
            'module' => $schema->string()->description('Module prefix, to filter, or when the same code exists in several modules.'),
            'status' => $schema->string()->enum(ChangeRequestCase::STATUSES)->description('With code: only test case tasks in this status.'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['code' => ['nullable', 'string', 'max:100'], 'module' => ['nullable', 'string', 'max:30'], 'status' => ['nullable', 'in:'.implode(',', ChangeRequestCase::STATUSES)]]);
        $project = $this->project();
        $changes = ChangeRequest::query()->where('project_id', $project->id)
            ->when(($data['code'] ?? '') !== '', fn ($q) => $q->where('code', $data['code']))
            ->when(($data['module'] ?? '') !== '', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('prefix', $data['module'])))
            ->with(['module', 'ticket'])->withCount(['cases', 'cases as open_count' => fn ($q) => $q->where('status', 'open')])
            ->orderByRaw('changed_on is null')->orderByDesc('changed_on')->orderByDesc('id')->limit(100)->get();
        $props = fn (ChangeRequest $c): array => [
            ...$c->only(['code', 'title', 'source']), 'changed_on' => $c->changed_on?->format('Y-m-d'), 'module' => $c->module?->prefix,
            'ticket' => $c->ticket === null ? null : "{$project->code}-{$c->ticket->number}",
            'test_case_tasks' => (int) $c->getAttribute('cases_count'), 'open' => (int) $c->getAttribute('open_count'),
        ];

        if (($data['code'] ?? '') === '') {
            return ['change_requests' => $changes->map($props)->all()];
        }

        abort_if($changes->isEmpty(), 404, __('mcp.not_found'));

        if ($changes->count() > 1) {
            return ['note' => 'Several change requests have this code. Call again with module.', 'change_requests' => $changes->map($props)->all()];
        }

        $c = $changes->first()->load(['requirements', 'cases']);
        $known = Requirement::query()->where('project_id', $project->id)->whereIn('req_id', $c->requirements->pluck('req_key'))
            ->withCount(['testCases' => fn ($q) => $q->where('is_deprecated', false)])->get()->keyBy('req_id');
        $cases = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', $c->cases->pluck('tc_key')->filter())->get()->keyBy('tc_id');
        $covered = fn (string $id): bool => (int) $known->get($id)?->getAttribute('test_cases_count') > 0;

        return [
            'change_request' => [...$props($c), 'description' => $c->description, 'source_file' => $c->source_file],
            'requirements' => $c->requirements->map(fn (ChangeRequestRequirement $r) => [
                'req_id' => $r->req_key, 'kind' => $r->kind, 'known' => $known->has($r->req_key), 'covered' => $covered($r->req_key),
            ])->all(),
            'test_case_tasks' => $c->cases->filter(fn (ChangeRequestCase $i) => ($data['status'] ?? '') === '' || $i->status === $data['status'])->map(function (ChangeRequestCase $i) use ($cases, $covered): array {
                $case = $i->tc_key === null ? null : $cases->get($i->tc_key);
                $wanted = preg_match_all('/REQ(?:-[A-Z0-9]+)+-\d+/', (string) $i->requirements, $m) ? $m[0] : [];

                return [
                    'tc_id' => $i->tc_key, ...$i->only(['action', 'requirements', 'reason', 'status', 'note']), 'known' => $case !== null,
                    'deprecated' => $case !== null && $case->is_deprecated,
                    // giống màn change request trên web: việc có vẻ đã làm xong
                    'looks_done' => match (true) {
                        $i->action === 'create' => $wanted !== [] && collect($wanted)->every($covered),
                        $case === null => false,
                        $i->action === 'deprecate' => $case->is_deprecated,
                        default => $i->case_version !== null && $case->version > $i->case_version,
                    },
                ];
            })->values()->all(),
        ];
    }
}
