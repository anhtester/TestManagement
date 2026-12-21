<?php

namespace App\Ingest;

use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Support\Facades\DB;

/**
 * Tầng nhập dùng chung cho tải file, REST API và MCP (docs/PLAN.md mục 2.2, 5.4, 6.2):
 * - khoá là REQ ID / TC ID / mã Story: có rồi thì cập nhật và tạo phiên bản mới, không đổi thì bỏ qua;
 * - một dòng lỗi không làm hỏng cả lô; mỗi file là một lô, hoàn tác được cả lô;
 * - xem trước (preview) và ghi (apply) đi cùng một đường tính, nên con số xem trước đúng với kết quả ghi.
 *
 * @phpstan-import-type Entry from Document
 *
 * @phpstan-type PlannedRow array{type: string, key: string, line: int, title: string, result: string, message: string|null, changed: list<string>, suspect: bool, warnings: list<string>}
 * @phpstan-type FileReport array{path: string, status: string, message: string|null, platform: string|null, needs_platform: bool, stats: array<string, int>, new_modules: list<string>, errors: list<string>, rows: list<PlannedRow>, batch: string|null}
 */
class IngestService
{
    private Project $project;

    private User $user;

    private bool $write = false;

    private bool $acceptSuspects = false;

    private Origin $origin;

    /** @var array<string, Module> prefix => module; module chưa ghi thì chưa có id */
    private array $modules = [];

    /** @var array<string, WorkItem> mã Story => ticket */
    private array $stories = [];

    /** @var array<string, Requirement|TestCase> loại:ID => bản ghi, kể cả trong thùng rác */
    private array $existing = [];

    /** @var array<string, string> loại:ID => file đã có dòng này trong cùng lần nhập */
    private array $seen = [];

    /** @var array<string, string> REQ ID => mã Story, gộp từ mọi file của lần nhập */
    private array $storyMap = [];

    /**
     * Xem trước: không ghi gì vào cơ sở dữ liệu.
     *
     * @param  list<Document>  $documents
     * @return list<FileReport>
     */
    public function preview(Project $project, User $user, array $documents, bool $acceptSuspects = false): array
    {
        return $this->run($project, $user, $documents, $acceptSuspects, write: false);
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
            foreach ($batch->items()->whereIn('result', ['created', 'updated'])->orderByDesc('id')->get() as $item) {
                $problem = $item->entity_type === 'work_item'
                    ? $this->revertStory($item, $user)
                    : $this->revertRecord($item, $user);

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
        $this->seen = $this->storyMap = [];
        $this->load($documents);

        // bảng Story trước (có tên chuẩn), rồi requirement, sau cùng là test case
        $rank = fn (Document $d) => $d->storyOfRequirement !== [] ? 0 : ($d->requirements !== [] ? 1 : 2);
        usort($documents, fn ($a, $b) => [$rank($a), $a->path] <=> [$rank($b), $b->path]);

        foreach ($documents as $document) {
            $this->storyMap += $document->storyOfRequirement;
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
        $keys = ['requirement' => [], 'test_case' => []];

        foreach ($documents as $d) {
            array_push($keys['requirement'], ...array_column($d->requirements, 'key'));
            array_push($keys['test_case'], ...array_column($d->testCases, 'key'));
        }

        foreach (WorkItem::withTrashed()->where('project_id', $this->project->id)->whereNotNull('external_code')->get() as $story) {
            $this->stories[(string) $story->external_code] = $story;
        }

        foreach (array_chunk($keys['requirement'], 500) as $chunk) {
            foreach (Requirement::withTrashed()->where('project_id', $this->project->id)->whereIn('req_id', $chunk)->get() as $r) {
                $this->existing['requirement:'.$r->req_id] = $r;
            }
        }

        foreach (array_chunk($keys['test_case'], 500) as $chunk) {
            foreach (TestCase::withTrashed()->where('project_id', $this->project->id)->whereIn('tc_id', $chunk)->get() as $t) {
                $this->existing['test_case:'.$t->tc_id] = $t;
            }
        }
    }

    /** @return FileReport */
    private function file(Document $d): array
    {
        $report = [
            'path' => $d->path, 'status' => 'ready', 'message' => null, 'platform' => $d->platform?->value,
            'needs_platform' => $d->platform === null && $d->testCases !== [],
            'stats' => ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'blocked' => 0],
            'new_modules' => [], 'errors' => $d->errors, 'rows' => [], 'batch' => null,
        ];

        if ($d->isEmpty()) {
            return [...$report, 'status' => 'ignored', 'message' => Message::get('no_table')];
        }

        // chọn cả thư mục docs/ có nhiều hệ thống: chỉ lấy phần của project này
        if ($d->hasDocsPath() && $d->namespace() !== $this->project->namespace) {
            return [...$report, 'status' => 'ignored', 'message' => Message::get('other_namespace', ['namespace' => $d->namespace() ?? 'docs/'])];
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

        foreach ([...$d->requirements, ...$d->testCases] as $entry) {
            $items[] = $this->record($entry, $d, $batch);
        }

        foreach ($items as [$row]) {
            $report['stats'][$row['result']]++;
        }

        $report['rows'] = array_column($items, 0);
        $report['new_modules'] = array_values(array_diff(array_keys($this->modules), array_keys($modulesBefore)));

        if ($batch !== null) {
            $report['batch'] = $this->finish($batch, $items, $report);
        }

        return $report;
    }

    public static function kind(Document $d): string
    {
        return $d->testCases !== [] ? 'test_cases' : ($d->requirements !== [] ? 'requirements' : 'stories');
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
            'project_id' => $this->project->id, 'kind' => self::kind($d), 'user_id' => $this->user->id,
            'file_name' => $d->path === '' ? null : mb_substr($d->path, -255), 'platform' => $d->platform?->value, 'status' => 'applied',
        ]);
    }

    private function denied(Document $d): ?string
    {
        foreach (['requirement' => $d->requirements !== [] || $d->stories !== [], 'test_case' => $d->testCases !== []] as $type => $has) {
            if ($has && ! $this->user->canInProject($this->project, $type.'.import')) {
                return Message::get('denied', ['permission' => __('perm.'.$type.'.import')]);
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

        if (! $this->origin->keepsEmptyBatch() && $stats['created'] + $stats['updated'] + $stats['blocked'] === 0 && $report['errors'] === []) {
            $batch->delete();

            return null;
        }

        $rows = [];

        foreach ($items as [$row, $extra]) {
            $rows[] = [
                'ingest_batch_id' => $batch->id, 'row_no' => $row['line'], 'entity_type' => $row['type'], 'entity_key' => $row['key'],
                'entity_id' => $extra['id'] ?? null, 'action' => 'upsert', 'result' => $row['result'],
                'version_before' => $extra['before'] ?? null, 'version_after' => $extra['after'] ?? null,
                'before' => isset($extra['fields']) ? json_encode($extra['fields'], JSON_UNESCAPED_UNICODE) : null,
                'message' => $row['message'] === null ? null : mb_substr($row['message'], 0, 255),
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            IngestBatchItem::query()->insert($chunk);
        }

        $modules = array_unique(array_filter(array_column(array_column($items, 1), 'module')));
        $batch->update([
            'module_id' => count($modules) === 1 ? reset($modules) : null,
            'row_count' => count($items), 'stats' => $stats, 'messages' => $report['errors'] ?: null,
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

        if ($ticket !== null) {
            if ($ticket->purged_at !== null) {
                return [[...$row, 'result' => 'blocked', 'message' => Message::get('purged')], null];
            }

            $trashed = $ticket->deleted_at !== null;

            if ($trashed && ! $this->wasReverted('work_item', $ticket->id)) {
                return [[...$row, 'result' => 'blocked', 'message' => Message::get('in_trash')], null];
            }

            // tên ở tiêu đề mục không được đè lên tên chuẩn đã có
            $rename = $story['canonical'] && $story['title'] !== '' && $story['title'] !== $ticket->title;

            if (! $rename && ! $trashed) {
                return [[...$row, 'result' => 'unchanged'], ['id' => $ticket->id, 'module' => $ticket->module_id]];
            }

            $before = ['title' => $ticket->title, 'trashed' => $trashed];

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
            'title' => $story['title'] !== '' ? $story['title'] : $story['code'], 'status' => 'todo', 'source' => 'import',
            'ingest_batch_id' => $batch?->id,
        ]);

        if ($this->write) {
            // cấp số ticket có khoá dòng: hai người nhập cùng lúc không trùng số
            $number = (int) DB::table('projects')->where('id', $this->project->id)->lockForUpdate()->value('next_work_item_number');
            DB::table('projects')->where('id', $this->project->id)->update(['next_work_item_number' => $number + 1]);
            $ticket->forceFill(['number' => $number, 'created_by' => $this->user->id, 'sort_order' => $number * 1000])->save();
        }

        $this->stories[$story['code']] = $ticket;

        return [[...$row, 'result' => 'created'], ['id' => $ticket->id, 'module' => $module->id]];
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

        $prefix = $this->prefix($entry['key'], $entry['type'] === 'test_case' ? 'TC' : 'REQ');

        if ($prefix === null) {
            return $blocked(Message::get('other_project', ['code' => $this->project->code]));
        }

        if (isset($this->seen[$id])) {
            return $blocked(Message::get('duplicate', ['file' => basename($this->seen[$id])]));
        }

        $this->seen[$id] = $d->path;

        foreach (SecretScanner::scan(implode("\n", array_filter($entry['attributes'], is_string(...)))) as $secret) {
            if ($secret['certain'] || ! $this->acceptSuspects) {
                return $blocked(Message::get('secret.'.$secret['kind'], ['hint' => $secret['hint']]), ! $secret['certain']);
            }
        }

        $model = $this->existing[$id] ?? null;

        // API chỉ gửi trường cần sửa: lấy tên đang có để người duyệt biết là mục nào
        if ($row['title'] === '' && $model !== null) {
            $row['title'] = mb_substr(MarkdownTables::plain((string) ($model instanceof TestCase ? $model->scenario : $model->title)), 0, 200);
        }

        if ($model?->purged_at !== null) {
            return $blocked(Message::get('purged'));
        }

        // gọi API được phép chỉ gửi trường cần sửa, nhưng tạo mới thì phải đủ trường tối thiểu
        if ($model === null && $entry['required'] !== []) {
            return $blocked(Message::get('required', ['fields' => implode(', ', $entry['required'])]));
        }

        $trashed = $model?->deleted_at !== null;

        // xoá có chủ ý thì không tự sống lại; mục vào thùng rác do hoàn tác lô thì nhập lại được
        if ($model !== null && $trashed && ! $this->wasReverted($entry['type'], $model->id)) {
            return $blocked(Message::get('in_trash'));
        }

        [$module, $problem] = $this->module($prefix, $d);

        if ($module === null) {
            return $blocked((string) $problem);
        }

        $attributes = [...$entry['attributes'], 'project_id' => $this->project->id, 'module_id' => $module->id, ...($d->path === '' ? [] : ['source_file' => mb_substr($d->path, -255)])];

        if ($entry['type'] === 'requirement') {
            $story = $this->stories[$entry['story'] ?? $this->storyMap[$entry['key']] ?? ''] ?? null;

            // file không nói REQ thuộc Story nào thì giữ liên kết đang có (có thể đã gắn tay trên web)
            if ($story !== null && $story->purged_at === null) {
                $attributes['story_id'] = $story->id ?? 0; // xem trước: Story sẽ tạo, chưa có số
            }
        }

        $model ??= $entry['type'] === 'test_case' ? new TestCase : new Requirement;
        $before = $model->exists ? $model->version : null;
        $changed = $model->changedBy($attributes);

        if ($model->exists && ! $trashed && $changed === []) {
            return [[...$row, 'result' => 'unchanged'], ['id' => $model->id, 'module' => $module->id]];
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
            ['id' => $model->id, 'module' => $module->id, 'before' => $before, 'after' => $model->version, 'fields' => $trashed ? ['trashed' => true] : null],
        ];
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

    /** Bản ghi nằm trong thùng rác vì lô tạo ra nó đã bị hoàn tác, không phải vì có người xoá. */
    private function wasReverted(string $type, int $id): bool
    {
        return IngestBatchItem::query()->where('entity_type', $type)->where('entity_id', $id)->latest('id')->value('result') === 'reverted';
    }

    private function revertRecord(IngestBatchItem $item, User $user): ?string
    {
        $class = $item->entity_type === 'test_case' ? TestCase::class : Requirement::class;
        $model = $class::withTrashed()->find($item->entity_id);

        if ($model === null || $model->purged_at !== null || $model->deleted_at !== null) {
            return Message::get('revert.deleted');
        }

        if ($model->version !== $item->version_after) {
            return Message::get('revert.changed');
        }

        // lô tạo mới, hoặc lô đưa từ thùng rác trở lại
        if ($item->version_before === null || ($item->before['trashed'] ?? false)) {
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

    private function revertStory(IngestBatchItem $item, User $user): ?string
    {
        $story = WorkItem::withTrashed()->find($item->entity_id);

        if ($story === null || $story->purged_at !== null || $story->deleted_at !== null) {
            return Message::get('revert.deleted');
        }

        if ($item->result === 'updated' && ! ($item->before['trashed'] ?? false)) {
            $story->forceFill(['title' => $item->before['title'] ?? $story->title, 'updated_by' => $user->id])->save();

            return null;
        }

        if ($story->requirements()->exists()) {
            return Message::get('revert.story_used');
        }

        $story->moveToTrash($user);

        return null;
    }
}
