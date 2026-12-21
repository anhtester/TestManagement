<?php

namespace App\Ingest;

use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Đưa requirement, test case, AMB, RISK vào thùng rác theo lô (docs/PLAN.md mục 6.2, 9.3). Không bao giờ xoá vĩnh viễn;
 * hoàn tác lô là lấy các mục ra lại.
 *
 * @phpstan-import-type PlannedRow from IngestService
 * @phpstan-import-type FileReport from IngestService
 */
class TrashService
{
    /** Dạng mã => [loại, model, cột mã, quyền] */
    private const KINDS = [
        '/^[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+$/' => ['test_case', TestCase::class, 'tc_id', 'test_case.delete'],
        '/^REQ(-[A-Z0-9]+)+-\d+$/' => ['requirement', Requirement::class, 'req_id', 'requirement.delete'],
        '/^AMB(-[A-Z0-9]+)+-\d+$/' => ['ambiguity', ModuleNote::class, 'code', 'requirement.delete'],
        '/^RISK(-[A-Z0-9]+)+-\d+$/' => ['risk', ModuleNote::class, 'code', 'requirement.delete'],
    ];

    /**
     * Mục nào xoá được, mục nào không và vì sao; chưa ghi gì.
     *
     * @param  list<string>  $codes
     * @return FileReport
     */
    public function plan(Project $project, User $user, array $codes): array
    {
        return $this->report(array_column($this->rows($project, $user, $codes), 0));
    }

    /**
     * @param  list<string>  $codes
     * @return FileReport
     */
    public function apply(Project $project, User $user, array $codes, Origin $origin): array
    {
        return DB::transaction(function () use ($project, $user, $codes, $origin): array {
            $items = $this->rows($project, $user, $codes);
            $report = $this->report(array_column($items, 0));
            $batch = $origin->batch;
            $values = [
                'kind' => 'trash', 'row_count' => count($items), 'stats' => $report['stats'],
                'status' => $report['stats']['deleted'] > 0 ? 'applied' : 'blocked',
            ];

            if ($batch === null) {
                $batch = IngestBatch::create([...$origin->batchAttributes(), ...$values, 'project_id' => $project->id, 'user_id' => $user->id]);
            } else {
                $batch->items()->delete();
                $batch->update($values);
            }

            foreach ($items as [$row, $model]) {
                if ($row['result'] === 'deleted') {
                    $model?->moveToTrash($user, $origin->token?->id);
                }

                $batch->items()->create([
                    'row_no' => $row['line'], 'entity_type' => $row['type'], 'entity_key' => $row['key'], 'entity_id' => $model?->id,
                    'action' => 'delete', 'result' => $row['result'], 'version_before' => $model?->version, 'version_after' => $model?->version,
                    'message' => $row['message'],
                ]);
            }

            activity('ingest')->causedBy($user)->performedOn($batch)->event('batch_applied')
                ->withProperties([...array_filter(['agent' => $batch->agent, 'model' => $batch->model]), ...$report['stats']])->log('batch_applied');

            return [...$report, 'batch' => $batch->code];
        });
    }

    /** Lấy một mục ra khỏi thùng rác khi hoàn tác lô; trả về lý do nếu không làm được. */
    public function undo(IngestBatchItem $item): ?string
    {
        $class = match ($item->entity_type) {
            'test_case' => TestCase::class,
            'requirement' => Requirement::class,
            default => ModuleNote::class,
        };
        $model = $class::withTrashed()->find($item->entity_id);

        if ($model === null || $model->purged_at !== null) {
            return Message::get('purged');
        }

        if ($model->deleted_at === null) {
            return Message::get('revert.restored');
        }

        $model->restoreFromTrash();

        return null;
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{0: PlannedRow, 1: Requirement|TestCase|ModuleNote|null}>
     */
    private function rows(Project $project, User $user, array $codes): array
    {
        $out = [];
        $allowed = [];

        foreach (array_values(array_unique($codes)) as $i => $code) {
            $row = ['type' => 'unknown', 'key' => mb_substr($code, 0, 60), 'line' => $i + 1, 'title' => '', 'result' => 'blocked', 'message' => null, 'changed' => [], 'suspect' => false, 'warnings' => []];
            $kind = null;

            foreach (self::KINDS as $pattern => $candidate) {
                $kind ??= preg_match($pattern, $code) ? $candidate : null;
            }

            if ($kind === null) {
                $out[] = [[...$row, 'message' => Message::get('trash_code')], null];

                continue;
            }

            [$type, $class, $column, $permission] = $kind;
            $model = $class::withTrashed()->where('project_id', $project->id)->where($column, $code)->first();
            $allowed[$permission] ??= $user->canInProject($project, $permission);
            $message = match (true) {
                ! $allowed[$permission] => Message::get('denied', ['permission' => __('perm.'.$permission)]),
                $model === null => Message::get('not_found'),
                $model->purged_at !== null => Message::get('purged'),
                $model->deleted_at !== null => Message::get('already_in_trash'),
                default => null,
            };
            $title = $model instanceof TestCase ? $model->scenario : $model?->title;
            $out[] = [[
                ...$row, 'type' => $type, 'title' => mb_substr(MarkdownTables::plain((string) $title), 0, 200),
                'result' => $message === null ? 'deleted' : 'blocked', 'message' => $message,
            ], $model];
        }

        return $out;
    }

    /**
     * @param  list<PlannedRow>  $rows
     * @return FileReport
     */
    private function report(array $rows): array
    {
        $deleted = count(array_filter($rows, fn ($row) => $row['result'] === 'deleted'));

        return [
            'path' => '', 'status' => 'ready', 'message' => null, 'platform' => null, 'needs_platform' => false,
            'stats' => ['deleted' => $deleted, 'blocked' => count($rows) - $deleted],
            'new_modules' => [], 'errors' => [], 'rows' => $rows, 'batch' => null,
        ];
    }
}
