<?php

namespace App\Ingest;

use App\Enums\Priority;
use App\Enums\RetestResult;
use App\Export\BugMarkdown;
use App\Export\RunMarkdown;
use App\Models\BugRetest;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\TestRuns\TestRunService;
use App\WorkItems\Statuses;
use App\WorkItems\WorkItemService;
use Illuminate\Validation\ValidationException;

/**
 * Nhập execution_report.md và BUG_*.md, gọi từ IngestService (docs/PLAN.md mục 2.2):
 * - lần chạy nhận ra bằng Run ID, kết quả bằng TC ID, bug bằng mã BUG_…; nhập lại là cập nhật;
 * - bug đã có thì chỉ nội dung theo file; trạng thái, priority, người phụ trách do người làm trên Kanban giữ,
 *   trừ khi file có thêm dòng retest mới.
 *
 * @phpstan-import-type PlannedRow from IngestService
 */
class ExecutionIngest
{
    /** Trường của bug lấy theo file mỗi lần nhập */
    private const BUG_CONTENT = ['title', 'description', 'severity', 'platform', 'environment', 'build', 'steps', 'expected', 'actual', 'found_on', 'test_case_id', 'test_result_id'];

    private Project $project;

    private User $user;

    private bool $write = false;

    private bool $acceptSuspects = false;

    private ?IngestBatch $batch = null;

    /** @var array<int, string> "loại:mã" của các dòng đã gặp trong cùng lần nhập */
    private array $seen = [];

    public function __construct(private TestRunService $runs, private RunPushService $results, private WorkItemService $tickets) {}

    /** @param  array<int, string>  $seen */
    public function begin(Project $project, User $user, bool $write, bool $acceptSuspects, ?IngestBatch $batch, array $seen): void
    {
        [$this->project, $this->user, $this->write, $this->acceptSuspects, $this->batch, $this->seen] = [$project, $user, $write, $acceptSuspects, $batch, $seen];
    }

    /** @return list<array{0: PlannedRow, 1: array<string, mixed>|null}> */
    public function run(Document $d): array
    {
        if ($d->run === null) {
            return [];
        }

        $head = $this->row('test_run', $d->run['code'], $d->run['line'], $d->run['name']);
        $run = $this->findRun($d->run['code']);
        $problem = match (true) {
            $d->run['error'] !== null => $d->run['error'],
            $run?->purged_at !== null => Message::get('purged'),
            $run?->deleted_at !== null && ! IngestBatchItem::wasReverted('test_run', $run->id, $run->deleted_at) => Message::get('in_trash'),
            $run !== null && $run->platform !== $d->platform => Message::get('other_platform', ['platform' => $run->platform->value]),
            default => $this->secret([$d->run['name'], ...array_values($d->run['attributes'])])[0],
        };

        if ($problem !== null || $d->platform === null) {
            return [[[...$head, 'message' => $problem, 'suspect' => $this->secret([$d->run['name'], ...array_values($d->run['attributes'])])[1]], null]];
        }

        // có kết quả rồi thì thôi "chưa chạy"
        $pending = array_values(array_filter($d->run['pending'] ?? [], fn (array $p) => ! in_array($p['key'], array_column($d->results, 'key'), true)));
        $cases = TestCase::withTrashed()->where('project_id', $this->project->id)->whereIn('tc_id', array_column([...$d->results, ...$pending], 'key'))->get()->keyBy('tc_id');
        $modules = $cases->only(array_column($d->results, 'key'))->pluck('module_id')->unique();
        $data = [...$d->run['attributes'], 'name' => $d->run['name'], 'module_id' => $modules->count() === 1 ? $modules->first() : null];
        $trashed = $run?->deleted_at !== null;
        $isNew = $run === null;
        $changed = $run === null ? [] : array_keys(array_filter(
            array_intersect_key($data, array_flip(['name', 'environment', 'build', 'device', 'note'])),
            fn (?string $value, string $field) => $value !== null && $value !== $run->getAttribute($field), ARRAY_FILTER_USE_BOTH,
        ));

        if ($this->write) {
            if ($run === null) {
                $run = $this->runs->create($this->project, $this->user, [...$data, 'platform' => $d->platform, 'external_code' => $d->run['code'], 'status' => $d->run['status'] ?? 'done'],
                    origin: ['source' => 'import', 'ingest_batch_id' => $this->batch?->id]);
            } else {
                $run->setRelation('project', $this->project);
                $trashed && $run->restoreFromTrash();
                $this->runs->update($run, $this->user, array_intersect_key($data, array_flip($changed)));
            }
        }

        $out = [[
            [...$head, 'result' => $isNew ? 'created' : ($changed !== [] || $trashed ? 'updated' : 'unchanged'), 'changed' => $changed],
            ['id' => $run?->id, 'module' => $data['module_id'], 'fields' => ['old' => null, 'new' => []]],
        ]];
        $done = [];
        $have = $run === null ? collect() : $run->results()->get()->keyBy('test_case_id');

        foreach ($d->results as $entry) {
            $row = $this->row('test_result', $entry['key'], $entry['line'], $entry['title']);
            $case = $cases->get($entry['key']);
            [$secret, $suspect] = $this->secret(array_values($entry['attributes']));
            $message = match (true) {
                $entry['error'] !== null => $entry['error'],
                isset($done[$entry['key']]) => Message::get('duplicate', ['file' => basename($d->path)]),
                $case === null => in_array('test_case:'.$entry['key'], $this->seen, true) ? null : Message::get('tc_missing'),
                $case->purged_at !== null => Message::get('purged'),
                $case->deleted_at !== null => Message::get('in_trash'),
                // xem trước: cùng lần nhập này có thể đổi nền tảng của test case
                $case->platform !== $d->platform && ($this->write || ! in_array('test_case:'.$entry['key'], $this->seen, true)) => Message::get('other_platform', ['platform' => $d->platform->value]),
                default => $secret,
            };
            $done[$entry['key']] = true;

            if ($message !== null) {
                $out[] = [[...$row, 'message' => $message, 'suspect' => $suspect && $message === $secret], null];

                continue;
            }

            /** @var TestResult|null $old */
            $old = $case === null ? null : $have->get($case->id);
            [$data, $same] = $this->merge($entry['attributes'], $old);

            if ($old !== null && $same) {
                $out[] = [[...$row, 'result' => 'unchanged'], ['id' => $old->id, 'module' => $case?->module_id]];

                continue;
            }

            if ($this->write && $case !== null) {
                try {
                    $saved = $this->results->store($run, $this->user, $case, $data, [
                        'source' => 'import', 'executed_at' => $run->finished_at ?? $run->started_at ?? now(),
                    ]);
                    $out[] = [[...$row, 'result' => $saved['result']], ['id' => $saved['id'], 'module' => $case->module_id, 'fields' => $saved['before'] ?? null]];
                } catch (ValidationException $e) {
                    $out[] = [[...$row, 'message' => mb_substr($e->getMessage(), 0, 255)], null];
                }

                continue;
            }

            $out[] = [[...$row, 'result' => $old === null ? 'created' : 'updated'], ['id' => $old?->id, 'module' => $case?->module_id]];
        }

        array_push($out, ...$this->pending($run, $d, $pending, $cases->all()));

        return $out;
    }

    /**
     * Kết quả trong file ghép với kết quả đang có: cùng kết luận thì phần file không ghi (kết quả từng bước, Actual của bản xuất cũ)
     * giữ nguyên. Kết luận khác là chạy lại, phần cũ không còn đúng nên bỏ.
     *
     * @param  array<string, string|null>  $data  phần file không ghi thì không có khoá
     * @return array{0: array<string, mixed>, 1: bool} dữ liệu để ghi; true nếu không khác gì đang lưu
     */
    private function merge(array $data, ?TestResult $old): array
    {
        if ($data['result'] === 'pass') {
            $data = [...$data, 'failed_step' => null, 'actual' => null]; // đạt thì không có hai ô này (TestRunService::record)
        }

        if ($old === null || $old->result?->value !== $data['result']) {
            return [$data, false];
        }

        $now = $this->runs->snapshot($old);

        foreach (['failed_step', 'actual', 'note'] as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === ReportDocument::stored($field, $now[$field])) {
                $data[$field] = $now[$field];
            }
        }

        if ($data['failed_step'] === $now['failed_step']) {
            $data['step_results'] = $now['step_results'];
        }

        return [$data, array_filter($data, fn (mixed $value, string $field): bool => $value !== $now[$field], ARRAY_FILTER_USE_BOTH) === []];
    }

    /**
     * Test case chưa chạy ghi trong file: thêm vào lần chạy nếu chưa có. Đã có thì để yên, kể cả khi trong hệ thống đã chấm.
     *
     * @param  list<array{key: string, line: int, title: string}>  $entries
     * @param  array<string, TestCase>  $cases
     * @return list<array{0: PlannedRow, 1: array<string, mixed>|null}>
     */
    private function pending(?TestRun $run, Document $d, array $entries, array $cases): array
    {
        $have = $entries === [] || $run === null ? [] : $run->results()->pluck('id', 'test_case_id')->all();
        $out = $add = $links = [];

        foreach ($entries as $entry) {
            $row = $this->row('test_result', $entry['key'], $entry['line'], $entry['title']);
            $case = $cases[$entry['key']] ?? null;
            // xem trước: test case, nền tảng của nó có thể do file khác trong cùng lần nhập mang vào
            $coming = ! $this->write && in_array('test_case:'.$entry['key'], $this->seen, true);

            if ($case !== null && isset($have[$case->id])) {
                $out[] = [...$row, 'result' => 'unchanged'];
                $links[] = ['id' => $have[$case->id], 'module' => $case->module_id];

                continue;
            }

            $message = match (true) {
                $case === null => $coming ? null : Message::get('tc_missing'),
                $case->purged_at !== null => Message::get('purged'),
                $case->deleted_at !== null => Message::get('in_trash'),
                $case->platform !== $d->platform && ! $coming => Message::get('other_platform', ['platform' => $d->platform?->value]),
                default => null,
            };

            if ($message !== null) {
                $out[] = [...$row, 'message' => $message];
                $links[] = null;

                continue;
            }

            $case !== null && $add[$case->id] = count($out);
            $out[] = [...$row, 'result' => 'created'];
            $links[] = ['id' => null, 'module' => $case?->module_id];
        }

        if ($this->write && $run !== null && $add !== []) {
            $this->runs->addCases($run, $this->user, array_keys($add), log: false);

            foreach ($run->results()->whereIn('test_case_id', array_keys($add))->get() as $result) {
                $i = $add[$result->test_case_id];
                $links[$i] = ['id' => $result->id, 'module' => $links[$i]['module'] ?? null, 'fields' => ['old' => null, 'new' => $this->runs->snapshot($result)]];
            }
        }

        return array_map(null, $out, $links);
    }

    /**
     * @param  array<string, string>  $statuses  mã bug => trạng thái trong danh mục
     * @return list<array{0: PlannedRow, 1: array<string, mixed>|null}>
     */
    public function bugs(Document $d, array $statuses): array
    {
        return array_map(function (array $entry) use ($statuses): array {
            $row = $this->row('work_item', $entry['key'], $entry['line'], $entry['title']);
            $ticket = WorkItem::withTrashed()->where('project_id', $this->project->id)->where('external_code', $entry['key'])->first()
                // bug tạo trên web rồi xuất ra file: khớp theo mã ticket ghi trong file
                ?? (($entry['ticket']['code'] ?? null) === $this->project->code
                    ? WorkItem::withTrashed()->where('project_id', $this->project->id)->where('type', 'bug')->whereNull('external_code')->where('number', $entry['ticket']['number'])->get()
                        ->first(fn (WorkItem $w) => BugMarkdown::isCodeOf($w, $entry['key']))
                    : null);
            [$secret, $suspect] = $this->secret([$entry['title'], ...array_values($entry['attributes']), ...array_column($entry['retests'], 'note')]);
            $trashed = $ticket?->deleted_at !== null;
            $message = match (true) {
                $entry['error'] !== null => $entry['error'],
                $ticket?->purged_at !== null => Message::get('purged'),
                $trashed && ! IngestBatchItem::wasReverted('work_item', $ticket->id, $ticket->deleted_at) => Message::get('in_trash'),
                default => $secret,
            };

            if ($message !== null) {
                return [[...$row, 'message' => $message, 'suspect' => $suspect && $message === $secret], null];
            }

            [$links, $warnings] = $this->links($entry['tc_id'], $entry['runs']);
            $row['warnings'] = $warnings;
            $data = array_filter([...$entry['attributes'], ...$links, 'title' => $entry['title']], fn ($value) => $value !== null);

            try {
                return $ticket === null ? $this->createBug($row, $entry['key'], $data, $entry['retests'], [$entry['status'] ?? null, $statuses[$entry['key']] ?? null], $entry['resolution'] ?? null)
                    : $this->updateBug($row, $ticket, $data, $entry['retests'], $trashed);
            } catch (ValidationException $e) {
                return [[...$row, 'result' => 'blocked', 'message' => mb_substr($e->getMessage(), 0, 255)], null];
            }
        }, $d->bugs);
    }

    /**
     * @param  PlannedRow  $row
     * @param  array<string, mixed>  $data
     * @param  list<array<string, string|null>>  $retests
     * @param  list<string|null>  $states  trạng thái ghi trong file, rồi trong danh mục: lấy cái đầu tiên dự án này có
     * @return array{0: PlannedRow, 1: array<string, mixed>|null}
     */
    private function createBug(array $row, string $code, array $data, array $retests, array $states, ?string $resolution): array
    {
        $row['result'] = 'created';

        if (! $this->write) {
            return [$row, null];
        }

        $last = $retests === [] ? null : $retests[count($retests) - 1]['result'];
        $statuses = Statuses::for($this->project);
        $status = collect($states)->filter()->map(fn (string $state) => $statuses->resolve($state))->first(fn (?string $key) => $key !== null);
        $status ??= $last === RetestResult::Fixed->value ? $statuses->closed() : $statuses->initial();
        $ticket = $this->tickets->create($this->project, $this->user, [
            ...$data, 'type' => 'bug', 'status' => $status, 'priority' => $data['priority'] ?? $this->project->bug_priority ?? Priority::Medium->value,
            'resolution' => $resolution ?? ($statuses->isClosed($status) ? 'fixed' : null),
        ], origin: ['source' => 'import', 'ingest_batch_id' => $this->batch?->id, 'external_code' => $code]);
        $this->addRetests($ticket, $retests);

        return [$row, ['id' => $ticket->id, 'module' => $ticket->module_id, 'fields' => ['old' => null, 'new' => $this->tickets->snapshot($ticket)]]];
    }

    /**
     * @param  PlannedRow  $row
     * @param  array<string, mixed>  $data
     * @param  list<array<string, string|null>>  $retests
     * @return array{0: PlannedRow, 1: array<string, mixed>|null}
     */
    private function updateBug(array $row, WorkItem $ticket, array $data, array $retests, bool $trashed): array
    {
        $ticket->setRelation('project', $this->project);
        // retest ghi trên web không có dấu vân tay: tính như khi xuất ra file, để nhập lại không thành lần retest mới
        $known = $ticket->retests()->with('testResult.run')->get()->flatMap(BugMarkdown::fingerprints(...))->all();
        $new = array_values(array_filter($retests, fn (array $r) => ! in_array($r['fingerprint'], $known, true)));
        $data = array_intersect_key($data, array_flip(self::BUG_CONTENT));

        // có lần retest mới thì trạng thái đi theo kết quả retest cuối
        if ($new !== []) {
            $last = RetestResult::from((string) $new[count($new) - 1]['result']);
            $data += match (true) {
                $last === RetestResult::Fixed => ['status' => $ticket->isClosed() ? $ticket->status : $ticket->statuses()->closed(), 'resolution' => 'fixed'],
                $last !== RetestResult::CannotVerify && ! WorkItemService::stillWorking($ticket) => ['status' => $ticket->statuses()->initial()],
                default => [],
            };
        }

        [$old, $resolved] = [$this->tickets->snapshot($ticket), $ticket->resolved_at?->toIso8601String()];
        $changed = array_keys(array_filter($data, fn (mixed $value, string $field) => $value !== $old[$field], ARRAY_FILTER_USE_BOTH));

        if ($changed === [] && $new === [] && ! $trashed) {
            return [[...$row, 'result' => 'unchanged'], ['id' => $ticket->id, 'module' => $ticket->module_id]];
        }

        $row = [...$row, 'result' => 'updated', 'changed' => $changed];

        if (! $this->write) {
            return [$row, ['id' => $ticket->id, 'module' => $ticket->module_id]];
        }

        $trashed && $ticket->restoreFromTrash();
        $this->tickets->update($ticket, $this->user, $data);
        $this->addRetests($ticket, $new);
        $after = $this->tickets->snapshot($ticket);
        $fields = array_flip(array_filter(array_keys($after), fn (string $f) => $after[$f] !== $old[$f]));

        return [$row, ['id' => $ticket->id, 'module' => $ticket->module_id, 'fields' => ['old' => array_intersect_key($old, $fields), 'new' => array_intersect_key($after, $fields), 'resolved_at' => $resolved]]];
    }

    /** @param  list<array<string, string|null>>  $retests */
    private function addRetests(WorkItem $ticket, array $retests): void
    {
        foreach ($retests as $r) {
            $resultId = $r['run'] === null || $ticket->bug?->test_case_id === null ? null
                : $this->findRun($r['run'], false)?->results()->where('test_case_id', $ticket->bug->test_case_id)->value('id');

            BugRetest::create([
                ...array_diff_key($r, ['run' => 1]), 'work_item_id' => $ticket->id, 'test_result_id' => $resultId,
                'retested_by' => $this->user->id, 'ingest_batch_id' => $this->batch?->id,
            ]);
        }
    }

    /**
     * Lần chạy theo Run ID. Lần chạy tạo trên web không lưu mã này: tính lại từ số và giờ tạo (RunMarkdown::code), phải khớp cả
     * hai. Chỉ khớp số thì file của dự án khác cùng mã dự án (bản cài khác) sẽ ghi đè lần chạy không liên quan.
     */
    private function findRun(string $code, bool $trashed = true): ?TestRun
    {
        $query = fn () => TestRun::query()->withTrashed($trashed)->where('project_id', $this->project->id);

        return $query()->where('external_code', $code)->first()
            ?? (preg_match('/^run_.+_r(\d+)$/', $code, $m)
                ? $query()->where('number', (int) $m[1])->get()->first(fn (TestRun $run) => RunMarkdown::code($run) === $code)
                : null);
    }

    /**
     * Nối bug với test case và kết quả chạy. Chưa có trong hệ thống thì vẫn nhập, kèm cảnh báo.
     *
     * @param  list<string>  $runs  lần chạy ưu tiên đứng trước
     * @return array{0: array<string, int>, 1: list<string>}
     */
    private function links(?string $tcId, array $runs): array
    {
        if ($tcId === null) {
            return [[], []];
        }

        $caseId = TestCase::query()->where('project_id', $this->project->id)->where('tc_id', $tcId)->value('id');

        if ($caseId === null) {
            return [[], in_array('test_case:'.$tcId, $this->seen, true) ? [] : [Message::get('bug_no_case', ['id' => $tcId])]];
        }

        foreach ($runs as $code) {
            $result = $this->findRun($code, false)?->results()->where('test_case_id', $caseId)->value('id');

            if ($result !== null) {
                return [['test_case_id' => (int) $caseId, 'test_result_id' => (int) $result], []];
            }
        }

        return [['test_case_id' => (int) $caseId], []];
    }

    /**
     * Bí mật trong một dòng, cùng luật với requirement và test case.
     *
     * @param  array<int, string|null>  $texts
     * @return array{0: string|null, 1: bool} lý do chặn; true nếu người nhập xác nhận được là dữ liệu thử
     */
    private function secret(array $texts): array
    {
        foreach (SecretScanner::scan(implode("\n", array_filter($texts))) as $secret) {
            if ($secret['certain'] || ! $this->acceptSuspects) {
                return [Message::get('secret.'.$secret['kind'], ['hint' => $secret['hint']]), ! $secret['certain']];
            }
        }

        return [null, false];
    }

    /** @return PlannedRow */
    private function row(string $type, string $key, int $line, string $title): array
    {
        return ['type' => $type, 'key' => $key, 'line' => $line, 'title' => $title, 'result' => 'blocked', 'message' => null, 'changed' => [], 'suspect' => false, 'warnings' => []];
    }
}
