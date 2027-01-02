<?php

namespace App\Ingest;

use App\Automation\AutomationService;
use App\Changes\ChangeService;
use App\Enums\NoteStatus;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\RequirementChange;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use App\Planning\ChecklistIngest;
use App\WorkItems\Statuses;
use App\WorkItems\WorkItemService;
use Illuminate\Support\Facades\DB;

/**
 * Tầng nhập dùng chung cho tải file, REST API và MCP (docs/PLAN.md mục 2.2, 5.4, 6.2):
 * - khoá là REQ ID / TC ID / mã Story: có rồi thì cập nhật và tạo phiên bản mới, không đổi thì bỏ qua;
 * - một dòng lỗi không làm hỏng cả lô; mỗi file là một lô, hoàn tác được cả lô;
 * - xem trước (preview) và ghi (apply) đi cùng một đường tính, nên con số xem trước đúng với kết quả ghi.
 *
 * @phpstan-import-type Entry from Document
 * @phpstan-import-type Change from Document
 *
 * @phpstan-type PlannedRow array{type: string, key: string, line: int, title: string, result: string, message: string|null, changed: list<string>, suspect: bool, warnings: list<string>, conflict?: bool}
 * @phpstan-type FileReport array{path: string, status: string, message: string|null, platform: string|null, needs_platform: bool, stats: array<string, int>, new_modules: list<string>, errors: list<string>, notices?: list<string>, rows: list<PlannedRow>, batch: string|null}
 */
class IngestService
{
    /** Bản ghi có mã, có phiên bản: loại dòng => [model, cột mã] */
    private const RECORDS = [
        'requirement' => [Requirement::class, 'req_id'],
        'test_case' => [TestCase::class, 'tc_id'],
        'ambiguity' => [ModuleNote::class, 'code'],
        'risk' => [ModuleNote::class, 'code'],
        'document' => [ProjectDocument::class, 'path'],
    ];

    public function __construct(private readonly TrashService $trash, private readonly TicketPushService $tickets, private readonly RunPushService $runs, private readonly ExecutionIngest $execution, private readonly AutomationService $automation, private readonly ChecklistIngest $checklists, private readonly ChangeService $changes, private readonly PlanPushService $plans, private readonly WorkItemService $items) {}

    private Project $project;

    private User $user;

    private bool $write = false;

    private bool $acceptSuspects = false;

    private Origin $origin;

    /** @var array<string, Module> prefix => module; module chưa ghi thì chưa có id */
    private array $modules = [];

    /** @var array<string, WorkItem> mã Story => ticket */
    private array $stories = [];

    /** @var array<string, Requirement|TestCase|ModuleNote|ProjectDocument> loại:ID => bản ghi, kể cả trong thùng rác */
    private array $existing = [];

    /** @var array<string, string> loại:ID => file đã có dòng này trong cùng lần nhập */
    private array $seen = [];

    /** @var array<string, string> REQ ID => mã Story, gộp từ mọi file của lần nhập */
    private array $storyMap = [];

    /** @var array<string, string> mã bug => trạng thái ghi trong danh mục bug */
    private array $bugStatuses = [];

    /**
     * Xem trước: không ghi gì vào cơ sở dữ liệu.
     *
     * @param  list<Document>  $documents
     * @return list<FileReport>
     */
    public function preview(Project $project, User $user, array $documents, bool $acceptSuspects = false, ?Origin $origin = null): array
    {
        return $this->run($project, $user, $documents, $acceptSuspects, write: false, origin: $origin);
    }

    /**
     * @param  list<Document>  $documents
     * @return list<FileReport>
     */
    public function apply(Project $project, User $user, array $documents, bool $acceptSuspects = false, ?Origin $origin = null): array
    {
        $reports = $this->run($project, $user, $documents, $acceptSuspects, write: true, origin: $origin);
        $this->relink($project);

        return $reports;
    }

    /**
     * Hoàn tác cả lô (docs/PLAN.md mục 6.2): bản ghi lô đã sửa về nội dung trước bằng một phiên bản mới; bản ghi lô
     * tạo ra thì vào thùng rác; bản ghi đã bị sửa tiếp sau lô thì bỏ qua và báo từng dòng.
     *
     * @return array{reverted: int, skipped: int}
     */
    public function revert(IngestBatch $batch, User $user): array
    {
        return DB::transaction(function () use ($batch, $user): array {
            $batch = IngestBatch::query()->lockForUpdate()->findOrFail($batch->id);
            abort_unless($batch->status === 'applied', 422);
            $count = ['reverted' => 0, 'skipped' => 0];

            // ngược thứ tự ghi: test case, requirement rồi mới tới Story chứa chúng
            foreach ($batch->items()->whereIn('result', ['created', 'updated', 'deleted'])->orderByDesc('id')->get() as $item) {
                $problem = match (true) {
                    $item->result === 'deleted' => $this->trash->undo($item),
                    $item->entity_type === 'change_request' => $this->changes->revert($item, $user),
                    str_starts_with($item->entity_type, 'checklist') => $this->checklists->revert($item, $user),
                    $item->entity_type === 'automation_run' => $this->automation->revert($item, $user),
                    in_array($item->entity_type, ['test_run', 'test_result'], true) => $this->runs->revert($item, $user),
                    in_array($item->entity_type, ['test_suite', 'milestone'], true) => $this->plans->revert($item, $user),
                    isset($item->before['new']) || $item->entity_type === 'comment' => $this->tickets->revert($item, $user),
                    $item->entity_type === 'work_item' => $this->revertStory($item, $user),
                    $item->entity_type === 'change' => $this->revertChange($item),
                    default => $this->revertRecord($item, $user),
                };

                $item->update(['result' => $problem === null ? 'reverted' : 'revert_skipped', 'message' => $problem]);
                $count[$problem === null ? 'reverted' : 'skipped']++;
            }

            $batch->update(['status' => 'reverted', 'reverted_by' => $user->id, 'reverted_at' => now()]);
            $this->relink($batch->project);
            activity('ingest')->causedBy($user)->performedOn($batch)->event('batch_reverted')
                ->withProperties([...array_filter(['file' => $batch->file_name]), ...$count])->log('batch_reverted');

            return $count;
        });
    }

    /**
     * Nối requirement ↔ test case theo cột REQ ID của test case, cả khi hai bên được nhập ở hai lần khác nhau.
     */
    public function relink(Project $project): void
    {
        $requirements = Requirement::withTrashed()->where('project_id', $project->id)->pluck('id', 'req_id');
        $want = [];

        foreach (TestCase::withTrashed()->where('project_id', $project->id)->whereNull('purged_at')->toBase()->get(['id', 'req_ids']) as $tc) {
            foreach (json_decode((string) $tc->req_ids, true) ?: [] as $reqId) {
                if ($requirements->has($reqId)) {
                    $want[$requirements[$reqId].':'.$tc->id] = ['requirement_id' => $requirements[$reqId], 'test_case_id' => $tc->id];
                }
            }
        }

        $have = [];

        foreach (DB::table('requirement_test_case')->whereIn('requirement_id', Requirement::withTrashed()->where('project_id', $project->id)->select('id'))->get() as $pair) {
            $have[$pair->requirement_id.':'.$pair->test_case_id] = (array) $pair;
        }

        foreach (array_diff_key($have, $want) as $pair) {
            DB::table('requirement_test_case')->where($pair)->delete();
        }

        foreach (array_chunk(array_values(array_diff_key($want, $have)), 500) as $chunk) {
            DB::table('requirement_test_case')->insertOrIgnore($chunk);
        }
    }

    /**
     * @param  list<Document>  $documents
     * @return list<FileReport>
     */
    private function run(Project $project, User $user, array $documents, bool $acceptSuspects, bool $write, ?Origin $origin = null): array
    {
        $this->origin = $origin ?? new Origin;
        [$this->project, $this->user, $this->acceptSuspects, $this->write] = [$project, $user, $acceptSuspects, $write];
        $this->seen = $this->storyMap = $this->bugStatuses = [];
        $this->load($documents);

        // bảng Story trước (có tên chuẩn), rồi requirement, test case, change request, lần chạy, sau cùng là bug trỏ tới lần chạy
        $rank = fn (Document $d) => match (true) {
            $d->bugs !== [] => 5,
            $d->run !== null => 4, // sau checklist: lần rà trỏ tới checklist
            $d->change !== null => 3, // trỏ tới requirement và test case, thường nằm cùng gói
            $d->storyOfRequirement !== [] => 0,
            $d->requirements !== [] => 1,
            default => 2,
        };
        // lần chạy theo số thứ tự cũ, để nhập cả dự án vào chỗ trống thì R1, R2… vẫn đúng thứ tự
        $order = fn (Document $d) => [$rank($d), $d->run['local']['number'] ?? 0, $d->path];
        usort($documents, fn ($a, $b) => $order($a) <=> $order($b));

        foreach ($documents as $document) {
            $this->storyMap += $document->storyOfRequirement;
            $this->bugStatuses += $document->bugStatuses;
        }

        return array_map(
            fn (Document $d) => $write ? DB::transaction(fn () => $this->file($d)) : $this->file($d),
            $documents,
        );
    }

    /** @param  list<Document>  $documents */
    private function load(array $documents): void
    {
        $this->modules = $this->project->modules()->get()->keyBy('prefix')->all();
        $this->stories = $this->existing = [];
        $keys = [];

        foreach ($documents as $d) {
            foreach ([...$d->requirements, ...$d->testCases, ...$d->notes, ...$d->documents] as $entry) {
                $keys[$entry['type']][] = $entry['key'];
            }
        }

        foreach (WorkItem::withTrashed()->where('project_id', $this->project->id)->whereNotNull('external_code')->get() as $story) {
            $this->stories[(string) $story->external_code] = $story;
        }

        foreach ($keys as $type => $list) {
            [$class, $column] = self::RECORDS[$type];

            foreach (array_chunk($list, 500) as $chunk) {
                foreach ($class::withTrashed()->where('project_id', $this->project->id)->whereIn($column, $chunk)->get() as $model) {
                    $this->existing[$type.':'.$model->getAttribute($column)] = $model;
                }
            }
        }
    }

    /** @return FileReport */
    private function file(Document $d): array
    {
        $report = [
            'path' => $d->path, 'status' => 'ready', 'message' => null, 'platform' => $d->platform?->value,
            'needs_platform' => $d->platform === null && ($d->testCases !== [] || $d->run !== null),
            'stats' => ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'blocked' => 0],
            'new_modules' => [], 'errors' => $d->errors, 'notices' => $d->notices, 'rows' => [], 'batch' => null,
        ];

        if ($d->isEmpty()) {
            return [...$report, 'status' => 'ignored', 'message' => $d->notices[0] ?? Message::get('no_table')];
        }

        // chọn cả thư mục docs/ có nhiều hệ thống: chỉ lấy phần của project này
        if ($d->hasDocsPath() && $d->namespace() !== $this->project->namespace) {
            return [...$report, 'status' => 'ignored', 'message' => Message::get('other_namespace', ['namespace' => $d->namespace() ?? 'docs/', 'own' => $this->project->namespace ?? 'docs/'])];
        }

        $denied = $this->denied($d);

        if ($denied !== null) {
            return [...$report, 'status' => 'denied', 'message' => $denied];
        }

        $modulesBefore = $this->modules;
        $batch = $this->write ? $this->openBatch($d) : null;
        $items = [];

        foreach ($d->stories as $story) {
            $items[] = $this->story($story, $d, $batch);
        }

        foreach ([...$d->requirements, ...$d->testCases, ...$d->notes, ...$d->documents] as $entry) {
            $items[] = $this->record($entry, $d, $batch);
        }

        $occurrences = [];

        foreach ($d->changes as $change) {
            $items[] = $this->change($change, $d, $batch, $occurrences);
        }

        if ($d->change !== null) {
            $prefix = $d->change['error'] === null ? $d->change['module'] : null;
            [$module, $problem] = $prefix === null ? [null, null] : $this->module($prefix, $d);
            array_push($items, ...$this->changes->import($this->project, $this->user, $d, $module, $problem, $this->write, $this->acceptSuspects, $batch));
        }

        array_push($items, ...$this->checklists->checklist($this->project, $this->user, $d, $this->write, $this->acceptSuspects, $batch));

        if (($d->run['checklist'] ?? null) !== null) {
            array_push($items, ...$this->checklists->run($this->project, $this->user, $d, $this->write, $this->acceptSuspects, $batch));
        } elseif ($d->run !== null || $d->bugs !== []) {
            $this->execution->begin($this->project, $this->user, $this->write, $this->acceptSuspects, $batch, array_keys($this->seen));
            array_push($items, ...$this->execution->run($d), ...$this->execution->bugs($d, $this->bugStatuses));
        }

        foreach ($items as [$row]) {
            $report['stats'][$row['result']]++;
        }

        $report['rows'] = array_column($items, 0);
        // Excel không nói nền tảng nhưng mọi test case đều đã có thì không phải hỏi
        $report['needs_platform'] = $report['needs_platform'] && ($d->run !== null || array_filter(
            $d->testCases, fn ($entry) => ! isset($this->existing['test_case:'.$entry['key']]) || $d instanceof MarkdownDocument,
        ) !== []);
        $report['new_modules'] = array_values(array_diff(array_keys($this->modules), array_keys($modulesBefore)));

        if ($batch !== null) {
            $report['batch'] = $this->finish($batch, $items, $report);
        }

        return $report;
    }

    public static function kind(Document $d): string
    {
        return match (true) {
            $d->run !== null => 'execution_report',
            $d->checklist !== null => 'checklist',
            $d->change !== null => 'change_request',
            $d->bugs !== [], $d->bugStatuses !== [] => 'bugs',
            $d->testCases !== [] => 'test_cases',
            $d->requirements !== [] => 'requirements',
            $d->stories !== [] => 'stories',
            $d->documents !== [] => 'documents',
            default => 'notes',
        };
    }

    /** Lô mới, hoặc lô đang chờ duyệt nay được ghi (bỏ các dòng "chờ duyệt" để ghi kết quả thật vào chỗ đó). */
    private function openBatch(Document $d): IngestBatch
    {
        $batch = $this->origin->batch;

        if ($batch !== null) {
            $batch->items()->delete();

            return $batch;
        }

        return IngestBatch::create([
            ...$this->origin->batchAttributes(),
            ...($d instanceof ExcelDocument ? ['source' => 'upload_xlsx'] : []),
            'project_id' => $this->project->id, 'kind' => self::kind($d), 'user_id' => $this->user->id,
            'file_name' => $d->path === '' ? null : mb_substr($d->path, -255), 'platform' => $d->platform?->value, 'status' => 'applied',
        ]);
    }

    private function denied(Document $d): ?string
    {
        $verb = $this->origin->source === 'web' ? 'edit' : 'import';
        $aboutRequirements = $d->requirements !== [] || $d->stories !== [] || $d->notes !== [] || $d->changes !== [] || $d->change !== null || $d->documents !== [];

        $needs = array_keys(array_filter([
            // sửa ngay trên web (AssetEditor) là quyền sửa; nhập file, API, MCP là quyền nhập
            'requirement.'.$verb => $aboutRequirements, 'test_case.'.$verb => $d->testCases !== [],
            'plan.manage' => $d->checklist !== null, 'test_run.manage' => $d->run !== null, 'test_case.view' => $d->run !== null, // như nút trên web (manageRuns)
            'bug.edit' => $d->bugs !== [],
        ]));

        foreach ($needs as $permission) {
            if (! $this->user->canInProject($this->project, $permission)) {
                return Message::get('denied', ['permission' => __('perm.'.$permission)]);
            }
        }

        return null;
    }

    /**
     * Lưu các dòng của lô. Nhập lại mà không có gì thay đổi thì không để lại lô rỗng trong lịch sử.
     *
     * @param  list<array{0: PlannedRow, 1: array<string, mixed>|null}>  $items
     * @param  FileReport  $report
     */
    private function finish(IngestBatch $batch, array $items, array $report): ?string
    {
        $stats = $report['stats'];

        if (! $this->origin->keepsEmptyBatch() && $stats['created'] + $stats['updated'] === 0
            && (! $this->origin->keepsBlocked || ($stats['blocked'] === 0 && $report['errors'] === []))) {
            $batch->delete();

            return null;
        }

        $rows = [];

        foreach ($items as [$row, $extra]) {
            $rows[] = [
                'ingest_batch_id' => $batch->id, 'row_no' => $row['line'], 'entity_type' => $row['type'],
                // đường dẫn tài liệu có thể dài hơn cột: giữ phần cuối, chỗ có tên file
                'entity_key' => mb_strlen($row['key']) > 120 ? '…'.mb_substr($row['key'], -119) : $row['key'],
                'entity_id' => $extra['id'] ?? null, 'action' => 'upsert', 'result' => $row['result'],
                'version_before' => $extra['before'] ?? null, 'version_after' => $extra['after'] ?? null,
                'before' => isset($extra['fields']) ? json_encode($extra['fields'], JSON_UNESCAPED_UNICODE) : null,
                // cảnh báo (giữ bản sửa trên web…) cũng phải tới người gửi, không thì họ tưởng đã ghi
                'message' => ($text = $row['message'] ?? implode(' ', $row['warnings'])) === '' ? null : mb_substr($text, 0, 255),
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            IngestBatchItem::query()->insert($chunk);
        }

        $modules = array_unique(array_filter(array_column(array_column($items, 1), 'module')));
        $batch->update([
            'module_id' => count($modules) === 1 ? reset($modules) : null,
            'row_count' => count($items), 'stats' => $stats, 'messages' => [...$report['errors'], ...($report['notices'] ?? [])] ?: null,
            'status' => $stats['created'] + $stats['updated'] + $stats['unchanged'] > 0 ? 'applied' : 'blocked',
        ]);
        activity('ingest')->causedBy($this->user)->performedOn($batch)->event('batch_applied')
            ->withProperties([...array_filter(['file' => $batch->file_name, 'agent' => $batch->agent, 'model' => $batch->model]), ...$stats])->log('batch_applied');

        return $batch->code;
    }

    /**
     * @param  array{code: string, title: string, line: int, canonical: bool}  $story
     * @return array{0: PlannedRow, 1: array<string, mixed>|null}
     */
    private function story(array $story, Document $d, ?IngestBatch $batch): array
    {
        $row = $this->row('work_item', $story['code'], $story['line'], $story['title']);
        $prefix = $this->prefix($story['code'], 'STORY');

        if ($prefix === null) {
            return [[...$row, 'result' => 'blocked', 'message' => Message::get('other_project', ['code' => $this->project->code])], null];
        }

        $ticket = $this->stories[$story['code']] ?? null;

        // chỉ xét khi tên này sắp được ghi: tạo mới, hoặc đổi tên theo bảng Story
        foreach ($ticket !== null && (! $story['canonical'] || $ticket->title === $story['title']) ? [] : SecretScanner::scan($story['title']) as $secret) {
            if ($secret['certain'] || ! $this->acceptSuspects) {
                return [[...$row, 'result' => 'blocked', 'message' => Message::get('secret.'.$secret['kind'], ['hint' => $secret['hint']]), 'suspect' => ! $secret['certain']], null];
            }
        }

        if ($ticket !== null) {
            if ($ticket->purged_at !== null) {
                return [[...$row, 'result' => 'blocked', 'message' => Message::get('purged')], null];
            }

            $trashed = $ticket->deleted_at !== null;

            if ($trashed && ! IngestBatchItem::wasReverted('work_item', $ticket->id, $ticket->deleted_at)) {
                return [[...$row, 'result' => 'blocked', 'message' => Message::get('in_trash')], null];
            }

            // tên ở tiêu đề mục không được đè lên tên chuẩn đã có
            $rename = $story['canonical'] && $story['title'] !== '' && $story['title'] !== $ticket->title;

            if (! $rename && ! $trashed) {
                return [[...$row, 'result' => 'unchanged'], ['id' => $ticket->id, 'module' => $ticket->module_id]];
            }

            $before = ['title' => $ticket->title, 'trashed' => $trashed, 'after' => ['title' => $rename ? $story['title'] : $ticket->title]];

            if ($this->write) {
                if ($trashed) {
                    $ticket->restoreFromTrash();
                }

                if ($rename) {
                    $ticket->forceFill(['title' => $story['title'], 'updated_by' => $this->user->id])->save();
                }
            }

            return [[...$row, 'result' => 'updated', 'changed' => $rename ? ['title'] : []], ['id' => $ticket->id, 'module' => $ticket->module_id, 'fields' => $before]];
        }

        [$module, $problem] = $this->module($prefix, $d);

        if ($module === null) {
            return [[...$row, 'result' => 'blocked', 'message' => $problem], null];
        }

        $ticket = new WorkItem([
            'project_id' => $this->project->id, 'type' => 'story', 'module_id' => $module->id, 'external_code' => $story['code'],
            'title' => $story['title'] !== '' ? $story['title'] : $story['code'], 'status' => Statuses::for($this->project)->initial(), 'source' => 'import',
            'ingest_batch_id' => $batch?->id,
        ]);

        if ($this->write) {
            $number = WorkItemService::nextNumber($this->project->id);
            $ticket->forceFill(['number' => $number, 'created_by' => $this->user->id, 'reporter_id' => $this->user->id, 'sort_order' => $number * WorkItem::SORT_STEP])->save();
        }

        $this->stories[$story['code']] = $ticket;

        return [[...$row, 'result' => 'created'], ['id' => $ticket->id, 'module' => $module->id, 'fields' => $this->write ? ['after' => $this->items->snapshot($ticket->fresh() ?? $ticket)] : null]];
    }

    /**
     * @param  Entry  $entry
     * @return array{0: PlannedRow, 1: array<string, mixed>|null}
     */
    private function record(array $entry, Document $d, ?IngestBatch $batch): array
    {
        $row = [...$this->row($entry['type'], $entry['key'], $entry['line'], $entry['title']), 'warnings' => $entry['warnings']];
        $blocked = fn (string $message, bool $suspect = false) => [[...$row, 'result' => 'blocked', 'message' => $message, 'suspect' => $suspect], null];
        $id = $entry['type'].':'.$entry['key'];

        if ($entry['error'] !== null) {
            return $blocked($entry['error']);
        }

        $isDocument = $entry['type'] === 'document'; // mã là đường dẫn, không có prefix module
        $prefix = $isDocument ? '' : $this->prefix($entry['key'], $entry['type'] === 'test_case' ? 'TC' : '');

        if ($prefix === null) {
            return $blocked(Message::get('other_project', ['code' => $this->project->code]));
        }

        if (isset($this->seen[$id])) {
            return $blocked(Message::get('duplicate', ['file' => basename($this->seen[$id])]));
        }

        $this->seen[$id] = $d->path;

        $model = $this->existing[$id] ?? null;

        foreach (SecretScanner::scan(implode("\n", array_filter([...$entry['attributes'], ...array_values($entry['attributes']['extra'] ?? [])], is_string(...)))) as $secret) {
            // chuỗi nghi ngờ đã có sẵn y nguyên trong hệ thống (người đã xác nhận khi nhập trên web): đồng bộ lại không
            // chặn lần nữa, để `tm sync push` không báo lỗi mãi với mục chẳng đổi gì
            $accepted = ! $secret['certain'] && $model !== null && $model->deleted_at === null && $model->changedBy($entry['attributes']) === [];

            if (! $accepted && ($secret['certain'] || ! $this->acceptSuspects)) {
                return $blocked(Message::get('secret.'.$secret['kind'], ['hint' => $secret['hint']]), ! $secret['certain']);
            }
        }

        // API chỉ gửi trường cần sửa: lấy tên đang có để người duyệt biết là mục nào
        if ($row['title'] === '' && $model !== null) {
            $row['title'] = mb_substr(MarkdownTables::plain((string) ($model instanceof TestCase ? $model->scenario : $model->title)), 0, 200);
        }

        if ($model?->purged_at !== null) {
            return $blocked(Message::get('purged'));
        }

        // gọi API được phép chỉ gửi trường cần sửa, nhưng tạo mới thì phải đủ trường tối thiểu
        if ($model === null && $entry['required'] !== []) {
            return $blocked($entry['required'] === ['platform'] ? Message::get('no_platform') : Message::get('required', ['fields' => implode(', ', $entry['required'])]));
        }

        $trashed = $model?->deleted_at !== null;

        // xoá có chủ ý thì không tự sống lại; mục vào thùng rác do hoàn tác lô thì nhập lại được
        if ($model !== null && $trashed && ! IngestBatchItem::wasReverted($entry['type'], $model->id, $model->deleted_at)) {
            return $blocked(Message::get('in_trash'));
        }

        [$module, $problem] = $isDocument ? [$this->modules[$d->pickedModule ?? ''] ?? $this->moduleOfPath($entry['key'], $model?->getAttribute('module_id')), null] : $this->module($prefix, $d);

        if ($module === null && ! $isDocument) {
            return $blocked((string) $problem);
        }

        $source = mb_substr($d->path, -255);
        // file Excel, file lẻ nhập trên web không phải nơi mục này nằm trong repo skills: giữ đường dẫn docs/… để tm sync pull tìm đúng file
        $elsewhere = $source === '' || (! str_starts_with($source, 'docs/') && str_starts_with((string) $model?->getAttribute('source_file'), 'docs/'));
        $attributes = [...$entry['attributes'], 'project_id' => $this->project->id, 'module_id' => $module?->id, ...($elsewhere ? [] : ['source_file' => $source])];

        if ($model === null && $entry['type'] === 'ambiguity') {
            $attributes += ['status' => NoteStatus::Open->value]; // nguồn không nói gì thì là chưa trả lời
        }

        if ($entry['type'] === 'requirement') {
            $story = $this->stories[$entry['story'] ?? $this->storyMap[$entry['key']] ?? ''] ?? null;

            // file không nói REQ thuộc Story nào thì giữ liên kết đang có (có thể đã gắn tay trên web)
            if ($story !== null && $story->purged_at === null) {
                $attributes['story_id'] = $story->id ?? 0; // xem trước: Story sẽ tạo, chưa có số
            } elseif ($entry['story'] === '' && $model instanceof Requirement && $model->story?->external_code !== null) {
                // API gửi story null là gỡ. Story tạo trên web không có mã nên API trả về null: gửi lại y nguyên thì không được gỡ nhầm
                $attributes['story_id'] = null;
            } elseif (($entry['story'] ?? '') !== '') {
                $row['warnings'][] = Message::get('story_unknown', ['code' => $entry['story']]);
            }
        }

        $model ??= new (self::RECORDS[$entry['type']][0]);
        $before = $model->exists ? $model->version : null;
        $changed = $model->changedBy($attributes);

        if ($model->exists && ! $trashed && $changed === []) {
            $this->follow($model, $attributes);

            return [[...$row, 'result' => 'unchanged'], ['id' => $model->id, 'module' => $module?->id]];
        }

        // mục đã sửa trên web: file / API cũ không được âm thầm đè mất
        if ($model->exists && ! $trashed && $this->origin->source !== 'web' && ! $this->origin->overwriteWeb) {
            $clash = $model->webConflict($attributes);

            if ($clash === 'keep') {
                $this->follow($model, $attributes);

                return [[...$row, 'result' => 'unchanged', 'warnings' => [...$row['warnings'], Message::get('kept_web')]], ['id' => $model->id, 'module' => $module?->id]];
            }

            if ($clash === 'conflict') {
                return [[...$row, 'result' => 'blocked', 'message' => Message::get('web_conflict'), 'conflict' => true], null];
            }
        }

        if ($this->write) {
            if ($trashed) {
                $model->restoreFromTrash();
            }

            $model->applyVersioned($attributes, $this->origin->changeSource(), $this->user, $batch?->id);
            $this->existing[$id] = $model;
        }

        return [
            [...$row, 'result' => $before === null ? 'created' : 'updated', 'changed' => $before === null ? [] : $changed],
            ['id' => $model->id, 'module' => $module?->id, 'before' => $before, 'after' => $model->version, 'fields' => $trashed ? ['trashed' => true] : null],
        ];
    }

    /**
     * Nội dung không đổi nhưng file đã chuyển chỗ trong repo, hoặc tài liệu nay mới có module: ghi lại nơi chứa, không thêm phiên bản.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function follow(TestCase|Requirement|ModuleNote|ProjectDocument $model, array $attributes): void
    {
        $place = array_filter([
            'source_file' => str_starts_with((string) ($attributes['source_file'] ?? ''), 'docs/') ? $attributes['source_file'] : null,
            'module_id' => $model instanceof ProjectDocument && $model->module_id === null ? $attributes['module_id'] : null,
        ]);

        if ($this->write && $place !== []) {
            $model->forceFill($place);
            $model->isDirty() && $model->saveQuietly();
        }
    }

    /**
     * Một dòng nhật ký thay đổi. Dòng không có mã nên nhận ra bằng vân tay; tóm tắt và TC cần xử lý thì sửa được.
     *
     * @param  Change  $change
     * @param  array<string, int>  $occurrences  số lần đã gặp mỗi vân tay trong lô này
     * @return array{0: PlannedRow, 1: array<string, mixed>|null}
     */
    private function change(array $change, Document $d, ?IngestBatch $batch, array &$occurrences): array
    {
        $attributes = $change['attributes'];
        $row = $this->row('change', implode(' · ', array_filter([$change['module'], $attributes['changed_on'] ?? null])), $change['line'], $change['title']);
        $blocked = fn (string $message, bool $suspect = false) => [[...$row, 'result' => 'blocked', 'message' => $message, 'suspect' => $suspect], null];

        if ($change['error'] !== null || $change['module'] === null) {
            return $blocked($change['error'] ?? Message::get('change_no_module'));
        }

        foreach (SecretScanner::scan(implode("\n", array_filter($attributes))) as $secret) {
            if ($secret['certain'] || ! $this->acceptSuspects) {
                return $blocked(Message::get('secret.'.$secret['kind'], ['hint' => $secret['hint']]), ! $secret['certain']);
            }
        }

        [$module, $problem] = $this->module($change['module'], $d);

        if ($module === null) {
            return $blocked((string) $problem);
        }

        $base = $module->prefix.RequirementChange::fingerprint($attributes);
        $occurrences[$base] = ($occurrences[$base] ?? -1) + 1;
        $fingerprint = RequirementChange::fingerprint($attributes, $occurrences[$base]);
        $row['key'] .= ' · '.substr($fingerprint, 0, 6);
        $model = $module->exists ? RequirementChange::query()->where('module_id', $module->id)->where('fingerprint', $fingerprint)->first() : null;
        $editable = array_intersect_key($attributes, array_flip(RequirementChange::EDITABLE));

        if ($model === null) {
            $model = new RequirementChange([...$attributes, 'project_id' => $this->project->id, 'module_id' => $module->id, 'fingerprint' => $fingerprint, 'ingest_batch_id' => $batch?->id]);
            $this->write && $model->save();

            return [[...$row, 'result' => 'created'], ['id' => $model->id, 'module' => $module->id]];
        }

        $before = $model->only(RequirementChange::EDITABLE);
        $changed = array_keys(array_diff_assoc($editable, $before));

        if ($changed === []) {
            return [[...$row, 'result' => 'unchanged'], ['id' => $model->id, 'module' => $module->id]];
        }

        if ($this->write) {
            $model->update([...$editable, 'ingest_batch_id' => $batch?->id]);
        }

        return [[...$row, 'result' => 'updated', 'changed' => $changed], ['id' => $model->id, 'module' => $module->id, 'fields' => $before]];
    }

    /** @return PlannedRow */
    private function row(string $type, string $key, int $line, string $title): array
    {
        return ['type' => $type, 'key' => $key, 'line' => $line, 'title' => $title, 'result' => 'blocked', 'message' => null, 'changed' => [], 'suspect' => false, 'warnings' => []];
    }

    /**
     * Prefix module trong mã, null nếu mã thuộc hệ thống khác:
     * REQ-LOGIN-01 · REQ-BK-USER-01 (project BK) · STORY-BK-USER-01 · CRM_LOGIN_TC_001.
     */
    private function prefix(string $key, string $kind): ?string
    {
        if ($kind === 'TC') {
            [$system, $prefix] = [...explode('_', $key), null, null];

            return $system === $this->project->code ? $prefix : null;
        }

        $parts = array_slice(explode('-', $key), 1, -1);

        if (count($parts) === 2 && $parts[0] === $this->project->code) {
            array_shift($parts);
        }

        return count($parts) === 1 && preg_match('/^[A-Z][A-Z0-9]*$/', $parts[0]) ? $parts[0] : null;
    }

    /** Module của tài liệu theo tên thư mục trong đường dẫn: docs/user-guides/login/… → LOGIN. Không khớp module nào thì là tài liệu chung. */
    private function moduleOfPath(string $path, ?int $current = null): ?Module
    {
        $folders = array_map(strtolower(...), array_slice(explode('/', $path), 0, -1));
        $fits = array_filter($this->modules, fn (Module $module): bool => $module->exists && in_array(strtolower($module->folder ?: $module->prefix), $folders, true));

        // hai module chung thư mục: tài liệu đang thuộc module nào thì giữ
        return array_find($fits, fn (Module $module): bool => $module->id === $current) ?? array_values($fits)[0] ?? null;
    }

    /**
     * Module theo prefix; chưa có thì tạo khi người nhập có quyền quản lý module.
     *
     * @return array{0: Module|null, 1: string|null}
     */
    private function module(string $prefix, Document $d): array
    {
        if (isset($this->modules[$prefix])) {
            return [$this->modules[$prefix], null];
        }

        if (! $this->user->canInProject($this->project, 'module.manage')) {
            return [null, Message::get('no_module', ['prefix' => $prefix])];
        }

        // module đã xoá mềm vẫn giữ prefix: không tạo trùng
        if (Module::onlyTrashed()->where('project_id', $this->project->id)->where('prefix', $prefix)->exists()) {
            return [null, Message::get('module_deleted', ['prefix' => $prefix])];
        }

        $info = $d->moduleInfo($prefix);
        $module = new Module(['prefix' => $prefix, 'name' => $info['name'] ?? $prefix, 'folder' => $info['folder']]);

        if ($this->write) {
            $this->project->modules()->save($module);
        }

        return [$this->modules[$prefix] = $module, null];
    }

    private function revertRecord(IngestBatchItem $item, User $user): ?string
    {
        [$class] = self::RECORDS[$item->entity_type];
        $model = $class::withTrashed()->find($item->entity_id);

        if ($model === null || $model->purged_at !== null || $model->deleted_at !== null) {
            return Message::get('revert.deleted');
        }

        if ($model->version !== $item->version_after) {
            return Message::get('revert.changed');
        }

        // lô tạo mới, hoặc lô đưa từ thùng rác trở lại
        if ($item->version_before === null || ($item->before['trashed'] ?? false)) {
            if ($model instanceof TestCase && $model->isUsed()) {
                return Message::get('has_runs');
            }

            $model->moveToTrash($user);

            return null;
        }

        $snapshot = $model->versions()->where('version', $item->version_before)->first()?->snapshot;

        if (! is_array($snapshot)) {
            return Message::get('revert.no_version');
        }

        // Story cũ có thể đã bị xoá vĩnh viễn sau đó
        if (isset($snapshot['story_id']) && ! WorkItem::withTrashed()->whereKey($snapshot['story_id'])->exists()) {
            $snapshot['story_id'] = null;
        }

        $model->applyVersioned($snapshot, 'revert', $user, $item->ingest_batch_id);

        return null;
    }

    /** Dòng nhật ký không có thùng rác: lô tạo ra thì bỏ, lô đã sửa thì về chữ cũ. */
    private function revertChange(IngestBatchItem $item): ?string
    {
        $change = RequirementChange::query()->find($item->entity_id);

        if ($change === null) {
            return Message::get('revert.deleted');
        }

        if ($change->ingest_batch_id !== $item->ingest_batch_id) {
            return Message::get('revert.changed');
        }

        if ($item->result === 'created') {
            $change->delete();
        } else {
            $change->update([...(array) $item->before, 'ingest_batch_id' => null]);
        }

        return null;
    }

    private function revertStory(IngestBatchItem $item, User $user): ?string
    {
        $story = WorkItem::withTrashed()->find($item->entity_id);

        if ($story === null || $story->purged_at !== null || $story->deleted_at !== null) {
            return Message::get('revert.deleted');
        }

        // lô ghi trước 24-12-2026 không lưu "after": không biết được thì hoàn tác như cũ
        $after = (array) ($item->before['after'] ?? []);
        $now = $this->items->snapshot($story);

        foreach ($after as $field => $value) {
            if ($now[$field] !== $value) {
                return Message::get('revert.changed');
            }
        }

        if ($item->result === 'updated' && ! ($item->before['trashed'] ?? false)) {
            $story->forceFill(['title' => $item->before['title'] ?? $story->title, 'updated_by' => $user->id])->save();

            return null;
        }

        if ($story->requirements()->exists()) {
            return Message::get('revert.story_used');
        }

        // có người chia việc, bình luận hay đính kèm vào Story này rồi thì giữ lại
        if ($after !== [] && ($story->children()->exists() || $story->comments()->exists() || $story->attachments()->exists())) {
            return Message::get('revert.changed');
        }

        $story->trashWithSubtasks($user);

        return null;
    }
}
