<?php

namespace App\Changes;

use App\Ingest\Document;
use App\Ingest\Message;
use App\Ingest\SecretScanner;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestCase;
use App\Models\ChangeRequestRequirement;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Change request: tính test case bị ảnh hưởng từ requirement đã đổi, nhập impact report, đánh dấu đã xử lý
 * (docs/PLAN.md mục 4, hạng mục 2). Quyền kiểm ở nơi gọi.
 *
 * @phpstan-import-type PlannedRow from \App\Ingest\IngestService
 *
 * @phpstan-type CaseRow array{tc_key: string|null, action: string, requirements: string|null, reason: string|null}
 */
class ChangeService
{
    /**
     * Test case phải xử lý khi các requirement này đổi: sửa → xem lại; bỏ → chuyển Deprecated, trừ khi test case còn phủ
     * requirement khác; requirement chưa có test case → viết mới.
     *
     * @param  array<string, string>  $requirements  REQ ID => added | changed | removed | unverified
     * @return list<CaseRow>
     */
    public function impact(Project $project, array $requirements): array
    {
        $found = Requirement::query()->where('project_id', $project->id)->whereIn('req_id', array_keys($requirements))
            ->with(['testCases' => fn ($q) => $q->where('is_deprecated', false)])->orderByRaw('length(req_id)')->orderBy('req_id')->get()->keyBy('req_id');
        $cases = $missing = [];

        foreach ($requirements as $key => $kind) {
            $covering = $found->get($key)->testCases ?? collect();

            if ($covering->isEmpty() && $kind !== 'removed') {
                $missing[] = $key;
            }

            foreach ($covering as $case) {
                /** @var TestCase $case */
                $kept = array_filter($case->req_ids ?? [], fn (string $id) => ($requirements[$id] ?? '') !== 'removed');
                $cases[$case->tc_id]['keys'][] = $key;
                $cases[$case->tc_id]['action'] = $kept === [] ? 'deprecate' : 'review';
            }
        }

        uksort($cases, strnatcmp(...));
        $rows = array_map(fn (string $id, array $c) => ['tc_key' => $id, 'action' => $c['action'], 'requirements' => implode(', ', $c['keys']), 'reason' => null], array_keys($cases), $cases);

        return $missing === [] ? $rows : [...$rows, ['tc_key' => null, 'action' => 'create', 'requirements' => implode(', ', $missing), 'reason' => null]];
    }

    /**
     * Ghi requirement và test case của một change request. Mục đã xử lý giữ nguyên trạng thái khi ghi lại.
     *
     * @param  array<string, string>  $requirements
     * @param  list<CaseRow>  $cases
     */
    public function save(ChangeRequest $change, array $requirements, array $cases): void
    {
        DB::transaction(function () use ($change, $requirements, $cases): void {
            $change->requirements()->delete();

            foreach ($requirements as $key => $kind) {
                $change->requirements()->create(['req_key' => $key, 'kind' => $kind]);
            }

            $id = fn (?string $key, string $action, ?string $requirements): string => $key ?? "{$action}|{$requirements}";
            $old = $change->cases()->get()->keyBy(fn (ChangeRequestCase $c) => $id($c->tc_key, $c->action, $c->requirements));
            $versions = TestCase::query()->where('project_id', $change->project_id)->whereIn('tc_id', array_filter(array_column($cases, 'tc_key')))->pluck('version', 'tc_id');
            $keep = [];

            foreach ($cases as $row) {
                $have = $old->get($id($row['tc_key'], $row['action'], $row['requirements']));
                $item = $have ?? new ChangeRequestCase(['change_request_id' => $change->id, 'case_version' => $row['tc_key'] === null ? null : ($versions[$row['tc_key']] ?? null)]);
                $item->fill($row)->save();
                $keep[] = $item->id;
            }

            // việc đã xử lý là hồ sơ: không còn tính ra từ requirement cũng giữ, cùng ghi chú và người làm
            $change->cases()->whereNotIn('id', $keep)->where('status', 'open')->delete();
        });
    }

    /** @param  list<int>  $ids */
    public function resolve(ChangeRequest $change, User $user, array $ids, string $status, ?string $note = null): int
    {
        $count = $change->cases()->whereIn('id', $ids)->where('status', '!=', $status)->reorder()->update([
            'status' => $status, 'note' => $note, 'resolved_by' => $status === 'open' ? null : $user->id, 'resolved_at' => $status === 'open' ? null : now(),
        ]);

        if ($count > 0) {
            activity('change_request')->causedBy($user)->performedOn($change)->event('impact_resolved')
                ->withChanges(['attributes' => array_filter(['count' => $count, 'result' => $status, 'note' => $note])])->log('impact_resolved');
        }

        return $count;
    }

    /**
     * @param  Module|null  $module  module của tài liệu; lúc xem trước có thể chưa ghi, vì nằm cùng gói với requirement
     * @param  string|null  $moduleProblem  vì sao không có module
     * @return list<array{0: PlannedRow, 1: array<string, mixed>|null}>
     */
    public function import(Project $project, User $user, Document $d, ?Module $module, ?string $moduleProblem, bool $write, bool $acceptSuspects, ?IngestBatch $batch): array
    {
        $c = $d->change;

        if ($c === null) {
            return [];
        }

        $row = ['type' => 'change_request', 'key' => $c['code'], 'line' => $c['line'], 'title' => $c['title'], 'result' => 'blocked', 'message' => null, 'changed' => [], 'suspect' => false, 'warnings' => []];
        $change = $module?->exists === false ? null : ChangeRequest::withTrashed()->where('project_id', $project->id)->where('code', $c['code'])->where('module_id', $module?->id)->first();
        $problem = match (true) {
            $c['error'] !== null => $c['error'],
            $moduleProblem !== null => $moduleProblem,
            $change?->purged_at !== null => Message::get('purged'),
            $change?->deleted_at !== null && ! IngestBatchItem::wasReverted('change_request', $change->id, $change->deleted_at) => Message::get('in_trash'),
            default => null,
        };

        if ($problem === null) {
            foreach (SecretScanner::scan(implode("\n", array_filter([$c['title'], $c['description'], ...array_column($c['cases'], 'reason')]))) as $secret) {
                if ($secret['certain'] || ! $acceptSuspects) {
                    $row['suspect'] = ! $secret['certain'];
                    $problem = Message::get('secret.'.$secret['kind'], ['hint' => $secret['hint']]);

                    break;
                }
            }
        }

        if ($problem !== null) {
            return [[[...$row, 'message' => $problem], null]];
        }

        // tài liệu chưa kể test case nào: tính từ requirement đang có trong hệ thống
        $cases = $c['cases'] === [] ? $this->impact($project, $c['requirements']) : $c['cases'];
        $before = $change === null ? null : $this->content($change, $cases);
        $after = ['title' => $c['title'], 'description' => $c['description'], 'changed_on' => $c['changed_on'], 'requirements' => $c['requirements'], 'cases' => $cases];
        $trashed = $change?->deleted_at !== null;

        if ($before !== null && self::sameContent($before, $after) && ! $trashed) {
            return [[[...$row, 'result' => 'unchanged'], ['id' => $change->id, 'module' => $module?->id]]];
        }

        if ($write) {
            $change ??= new ChangeRequest(['project_id' => $project->id, 'module_id' => $module?->id, 'code' => $c['code'], 'source' => 'import', 'ingest_batch_id' => $batch?->id]);
            $trashed && $change->restoreFromTrash();
            $change->fill([...array_intersect_key($after, array_flip(['title', 'description', 'changed_on'])), 'source_file' => mb_substr($d->path, -255)]);
            $change->forceFill(['updated_by' => $user->id, 'created_by' => $change->created_by ?? $user->id])->save();
            $this->save($change, $c['requirements'], $cases);
        }

        return [[[...$row, 'result' => $before === null ? 'created' : 'updated'], ['id' => $change?->id, 'module' => $module?->id, 'fields' => ['old' => $trashed ? null : $before, 'after' => $write ? $this->content($change, []) : null]]]];
    }

    public function revert(IngestBatchItem $item, User $user): ?string
    {
        $change = ChangeRequest::query()->find($item->entity_id);

        if ($change === null) {
            return Message::get('revert.deleted');
        }

        // lô ghi trước 24-12-2026 không lưu nội dung sau khi ghi: chỉ biết được qua việc đã xử lý
        $after = $item->before['after'] ?? null;

        if ($change->cases()->where('status', '!=', 'open')->exists() || ($after !== null && ! self::sameContent($this->content($change, []), $after))) {
            return Message::get('revert.changed');
        }

        $old = $item->before['old'] ?? null;

        if ($old === null) {
            $change->moveToTrash($user);

            return null;
        }

        $change->fill(array_intersect_key($old, array_flip(['title', 'description', 'changed_on'])))->save();
        $this->save($change, $old['requirements'], $old['cases']);

        return null;
    }

    /**
     * Hoàn tác tạo lại dòng test case nên thứ tự có thể khác: so không tính thứ tự.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function sameContent(array $a, array $b): bool
    {
        $sorted = function (array $content): array {
            usort($content['cases'], fn (array $x, array $y) => [$x['tc_key'], $x['action'], $x['requirements']] <=> [$y['tc_key'], $y['action'], $y['requirements']]);

            return $content;
        };

        return $sorted($a) == $sorted($b);
    }

    /**
     * Nội dung đang lưu, để so với file. Việc đã xử lý mà file không còn kể (giữ lại làm hồ sơ) thì không tính, không thì
     * mỗi lần đồng bộ lại báo "đã cập nhật".
     *
     * @param  list<CaseRow>  $incoming
     * @return array{title: string, description: string|null, changed_on: string|null, requirements: array<string, string>, cases: list<CaseRow>}
     */
    private function content(ChangeRequest $change, array $incoming): array
    {
        $key = fn (?string $tc, string $action, ?string $requirements): string => $tc ?? "{$action}|{$requirements}";
        $listed = array_map(fn (array $c) => $key($c['tc_key'], $c['action'], $c['requirements']), $incoming);
        $cases = $change->cases()->get()->reject(fn (ChangeRequestCase $c) => $c->status !== 'open' && ! in_array($key($c->tc_key, $c->action, $c->requirements), $listed, true));

        return [
            'title' => $change->title, 'description' => $change->description, 'changed_on' => $change->changed_on?->format('Y-m-d'),
            'requirements' => $change->requirements()->get()->mapWithKeys(fn (ChangeRequestRequirement $r) => [$r->req_key => $r->kind])->all(),
            'cases' => array_values($cases->map(fn (ChangeRequestCase $c) => ['tc_key' => $c->tc_key, 'action' => $c->action, 'requirements' => $c->requirements, 'reason' => $c->reason])->all()),
        ];
    }
}
