<?php

namespace App\Ingest;

use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\User;
use App\Notifications\BatchWaitingNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Cổng máy gọi (REST, MCP): ghi thường ghi thẳng, thao tác nguy hiểm của token thường vào hàng chờ duyệt
 * (docs/PLAN.md mục 6.2). Việc ghi do IngestService làm, cùng bộ luật với nhập file.
 *
 * @phpstan-import-type FileReport from IngestService
 * @phpstan-import-type File from ImportFiles
 */
class PushService
{
    public function __construct(private IngestService $ingest, private TrashService $trash) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{batch: IngestBatch|null, report: FileReport|null, replayed: bool} batch null khi không có gì thay đổi
     */
    public function push(Project $project, ApiToken $token, User $owner, array $payload, string $source, ?string $key = null): array
    {
        $hash = hash('sha256', (string) json_encode($payload));

        if ($key !== null && $old = self::replay($token, $key, $hash)) {
            return $old;
        }

        $document = new JsonDocument($payload);
        $origin = new Origin(
            source: $source,
            token: $token,
            agent: self::label($payload['agent'] ?? $token->agent, 50),
            model: self::label($payload['model'] ?? null, 100),
            idempotencyKey: $key,
            payloadHash: $hash,
        );

        [$plan] = $this->ingest->preview($project, $owner, [$document]);
        abort_if($plan['status'] === 'denied', 403, (string) $plan['message']);
        $reason = $token->is_trusted ? null : $this->reviewReason($project, $document, $plan);

        try {
            if ($reason !== null) {
                return ['batch' => $this->park($project, $owner, IngestService::kind($document), $document->payloadWithoutBlocked($plan['rows']), $plan, $origin, $reason), 'report' => $plan, 'replayed' => false];
            }

            [$report] = $this->ingest->apply($project, $owner, [$document], origin: $origin);
        } catch (UniqueConstraintViolationException $e) {
            // hai lần gọi cùng khoá tới cùng lúc: lần sau nhận kết quả của lần trước
            $old = $key !== null ? self::replay($token, $key, $hash) : null;

            return $old ?? throw $e;
        }

        return [
            'batch' => $report['batch'] === null ? null : IngestBatch::query()->where('code', $report['batch'])->firstOrFail(),
            'report' => $report,
            'replayed' => false,
        ];
    }

    /**
     * Đồng bộ nhiều file Markdown trong một lần gọi (tm sync push). Mỗi file là một lô như khi nhập trên web; file nào
     * vượt ngưỡng thì riêng file đó chờ duyệt. Dòng trông như mật khẩu luôn bị chặn: chỉ người nhập trên web mới xác nhận được.
     *
     * @param  list<File>  $files
     * @param  string  $source  kênh ghi vào lô và nhật ký: api hoặc mcp
     * @return list<array{report: FileReport, review_reason: string|null}>
     */
    public function files(Project $project, ApiToken $token, User $owner, array $files, bool $dryRun, ?string $agent = null, ?string $model = null, string $source = 'api'): array
    {
        $documents = ImportFiles::read($files);
        $byPath = $filesByPath = [];

        foreach ($documents as $i => $document) {
            $byPath[$document->path] = $document;
            $filesByPath[$document->path] = [...$files[$i], 'path' => $document->path];
        }

        $origin = new Origin($source, $token, self::label($agent ?? $token->agent, 50), self::label($model, 100), keepsBlocked: false);
        $reports = $reasons = [];

        foreach ($this->ingest->preview($project, $owner, array_values($byPath)) as $plan) {
            $reports[$plan['path']] = $plan;

            if ($plan['status'] === 'ready' && ! $token->is_trusted && $reason = $this->reviewReason($project, $byPath[$plan['path']], $plan)) {
                $reasons[$plan['path']] = $reason;
            }
        }

        if (! $dryRun) {
            foreach ($reasons as $path => $reason) {
                $plan = $reports[$path];
                $hash = hash('sha256', $path."\n".($filesByPath[$path]['content'] ?? ''));
                $waiting = IngestBatch::query()->where('project_id', $project->id)->where('token_id', $token->id)->where('status', 'pending_review')->where('payload_hash', $hash)->first();

                // đẩy lại đúng file đang chờ duyệt: trả lại lô đó, không xếp thêm một lô y hệt
                if ($waiting !== null) {
                    $reports[$path] = [...$plan, 'batch' => $waiting->code];

                    continue;
                }

                $blocked = array_column(array_filter($plan['rows'], fn ($row) => $row['result'] === 'blocked'), 'line');
                $payload = ['file' => ImportFiles::parkable($filesByPath[$path], $blocked)];
                $batch = $this->park($project, $owner, IngestService::kind($byPath[$path]), $payload, $plan, $origin, $reason);
                $batch->update(['payload_hash' => $hash, 'file_name' => mb_substr($path, -255), 'platform' => $byPath[$path]->platform?->value]);
                $reports[$path] = [...$plan, 'batch' => $batch->code];
            }

            foreach ($this->ingest->apply($project, $owner, array_values(array_diff_key($byPath, $reasons)), origin: $origin) as $report) {
                $reports[$report['path']] = $report;
            }
        }

        return array_map(fn (array $report) => ['report' => $report, 'review_reason' => $reasons[$report['path']] ?? null], array_values($reports));
    }

    /**
     * Đưa các mục vào thùng rác. Luôn là thao tác nguy hiểm: token thường phải chờ duyệt, dù chỉ một mục.
     *
     * @param  list<string>  $codes
     * @return array{batch: IngestBatch|null, report: FileReport|null, replayed: bool} batch null khi không mục nào xoá được
     */
    public function trash(Project $project, ApiToken $token, User $owner, array $codes, string $source, ?string $model = null, ?string $key = null): array
    {
        $codes = array_values(array_unique($codes));
        $hash = hash('sha256', (string) json_encode(['trash' => $codes]));

        if ($key !== null && $old = self::replay($token, $key, $hash)) {
            return $old;
        }

        $origin = new Origin($source, $token, self::label($token->agent, 50), self::label($model, 100), $key, $hash);
        $plan = $this->trash->plan($project, $owner, $codes);
        // key của dòng cắt còn 120 ký tự: lấy mã gốc theo số dòng, đường dẫn tài liệu có thể dài hơn
        $allowed = array_values(array_map(fn ($row): string => $codes[$row['line'] - 1], array_filter($plan['rows'], fn ($row) => $row['result'] === 'deleted')));

        if ($allowed === []) {
            return ['batch' => null, 'report' => $plan, 'replayed' => false];
        }

        if (! $token->is_trusted) {
            return ['batch' => $this->park($project, $owner, 'trash', ['trash' => $allowed], $plan, $origin, 'delete'), 'report' => $plan, 'replayed' => false];
        }

        $report = $this->trash->apply($project, $owner, $codes, $origin);

        return ['batch' => IngestBatch::query()->where('code', $report['batch'])->firstOrFail(), 'report' => $report, 'replayed' => false];
    }

    /** Duyệt: tính lại trên dữ liệu hiện tại rồi ghi, đứng tên người sở hữu token. */
    public function approve(IngestBatch $batch, User $reviewer): IngestBatch
    {
        return DB::transaction(function () use ($batch, $reviewer): IngestBatch {
            $batch = $this->lockPending($batch);
            $owner = $batch->user;
            abort_if($owner === null, 422, __('imports.owner_gone'));
            abort_if(! is_array($batch->payload), 422);

            $origin = new Origin($batch->source, $batch->token, $batch->agent, $batch->model, $batch->idempotency_key, $batch->payload_hash, $batch);
            $report = isset($batch->payload['trash'])
                ? $this->trash->apply($batch->project, $owner, $batch->payload['trash'], $origin)
                : $this->ingest->apply($batch->project, $owner, [self::document($batch->payload)], origin: $origin)[0];
            // ignored: dự án đã đổi namespace, file không còn thuộc dự án này; duyệt mà không ghi gì thì phải nói
            abort_if(in_array($report['status'], ['denied', 'ignored'], true), 422, (string) $report['message']);

            $batch->refresh()->update(['payload' => null, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
            activity('ingest')->causedBy($reviewer)->performedOn($batch)->event('batch_approved')
                ->withProperties($batch->stats ?? [])->log('batch_approved');

            return $batch;
        });
    }

    public function reject(IngestBatch $batch, ?User $reviewer): void
    {
        DB::transaction(function () use ($batch, $reviewer): void {
            $batch = $this->lockPending($batch);
            $batch->items()->where('result', 'pending')->update(['result' => 'rejected']);
            $batch->update(['status' => 'rejected', 'payload' => null, 'reviewed_by' => $reviewer?->id, 'reviewed_at' => now()]);
            activity('ingest')->causedBy($reviewer)->performedOn($batch)->event('batch_rejected')->log('batch_rejected');
        });
    }

    /**
     * Xem trước một lô đang chờ, tính trên dữ liệu hiện tại.
     *
     * @return FileReport|null
     */
    public function plan(IngestBatch $batch): ?array
    {
        if ($batch->status !== 'pending_review' || ! is_array($batch->payload) || $batch->user === null) {
            return null;
        }

        return isset($batch->payload['trash'])
            ? $this->trash->plan($batch->project, $batch->user, $batch->payload['trash'])
            : $this->ingest->preview($batch->project, $batch->user, [self::document($batch->payload)])[0];
    }

    /**
     * Nội dung lô đang chờ: một file Markdown (tm sync push) hoặc JSON.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function document(array $payload): Document
    {
        return isset($payload['file']) ? ImportFiles::document($payload['file']) : new JsonDocument($payload);
    }

    private function lockPending(IngestBatch $batch): IngestBatch
    {
        $batch = IngestBatch::query()->lockForUpdate()->findOrFail($batch->id);
        abort_unless($batch->status === 'pending_review', 422);

        return $batch;
    }

    /** @return array{batch: IngestBatch, report: null, replayed: true}|null */
    public static function replay(ApiToken $token, string $key, string $hash): ?array
    {
        $batch = IngestBatch::query()->where('token_id', $token->id)->where('idempotency_key', $key)->first();

        if ($batch === null) {
            return null;
        }

        // token cá nhân vào nhiều dự án: khoá đã dùng ở dự án khác không được trả lô của dự án đó
        abort_if($batch->payload_hash !== $hash || $batch->project_id !== $token->currentProject()?->id, 409, Message::get('key_reused'));

        return ['batch' => $batch, 'report' => null, 'replayed' => true];
    }

    /**
     * Vì sao lô phải chờ duyệt, null nếu ghi thẳng được. Ngưỡng của project: ReviewLimits.
     *
     * @param  FileReport  $plan
     */
    private function reviewReason(Project $project, Document $document, array $plan): ?string
    {
        $limits = ReviewLimits::for($project);
        $updated = array_values(array_filter($plan['rows'], fn ($row) => $row['result'] === 'updated'));
        $deprecating = [];

        foreach ([...$document->requirements, ...$document->testCases] as $entry) {
            if (($entry['attributes']['is_deprecated'] ?? false) || ($entry['attributes']['status'] ?? null) === 'deprecated') {
                $deprecating[$entry['type'].':'.$entry['key']] = true;
            }
        }

        $deprecated = array_filter($updated, fn ($row) => isset($deprecating[$row['type'].':'.$row['key']])
            && array_intersect($row['changed'], ['is_deprecated', 'status']) !== []);

        if (count($deprecated) >= $limits['deprecated_rows']) {
            return 'bulk_deprecate';
        }

        if (count($updated) > $limits['updated_rows']) {
            return 'over_threshold';
        }

        // tỉ lệ test case bị sửa của từng module; tạo mới không tính
        $changed = array_count_values(array_map(
            fn ($row) => explode('_', $row['key'])[1] ?? '',
            array_filter($updated, fn ($row) => $row['type'] === 'test_case'),
        ));
        $changed = array_filter($changed, fn (int $count) => $count >= $limits['module_min_rows']);

        if ($changed === []) {
            return null;
        }

        $totals = TestCase::query()->join('modules', 'modules.id', '=', 'test_cases.module_id')
            ->where('test_cases.project_id', $project->id)->whereIn('modules.prefix', array_keys($changed))->toBase()
            ->selectRaw('modules.prefix as prefix, count(*) as total')->groupBy('modules.prefix')->pluck('total', 'prefix');

        foreach ($changed as $prefix => $count) {
            if ($count * 100 > (int) ($totals[$prefix] ?? 0) * $limits['module_percent']) {
                return 'over_threshold';
            }
        }

        return null;
    }

    /**
     * Cất lô vào hàng chờ, chưa ghi gì vào requirement, test case.
     *
     * @param  array<string, mixed>  $payload  nội dung để ghi khi được duyệt, đã bỏ dòng bị chặn
     * @param  FileReport  $plan
     */
    private function park(Project $project, User $owner, string $kind, array $payload, array $plan, Origin $origin, string $reason): IngestBatch
    {
        return DB::transaction(function () use ($project, $owner, $kind, $payload, $plan, $origin, $reason): IngestBatch {
            $batch = IngestBatch::create([
                ...$origin->batchAttributes(),
                'project_id' => $project->id, 'user_id' => $owner->id, 'kind' => $kind,
                'status' => 'pending_review', 'review_reason' => $reason,
                'row_count' => count($plan['rows']), 'stats' => $plan['stats'], 'messages' => [...$plan['errors'], ...($plan['notices'] ?? [])] ?: null,
                'payload' => $payload,
            ]);

            foreach (array_chunk($plan['rows'], 200) as $chunk) {
                IngestBatchItem::query()->insert(array_map(fn ($row) => [
                    'ingest_batch_id' => $batch->id, 'row_no' => $row['line'], 'entity_type' => $row['type'], 'entity_key' => $row['key'],
                    'action' => $kind === 'trash' ? 'delete' : 'upsert', 'result' => $row['result'] === 'blocked' ? 'blocked' : 'pending',
                    'message' => $row['message'] === null ? null : mb_substr($row['message'], 0, 255),
                ], $chunk));
            }

            activity('ingest')->causedBy($owner)->performedOn($batch)->event('batch_pending')
                ->withProperties(['reason' => $reason, ...$plan['stats']])->log('batch_pending');
            BatchWaitingNotification::send($batch->setRelation('project', $project)->setRelation('user', $owner));

            return $batch;
        });
    }

    public static function label(mixed $value, int $max): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
    }
}
