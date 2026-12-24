<?php

namespace App\Ingest;

use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\User;
use App\WorkItems\TicketText;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Khung ghi theo lô cho những thứ không có phiên bản: ticket, comment, lần chạy, kết quả. Mỗi lần máy gọi là một lô,
 * gửi lại cùng khoá thì trả kết quả cũ, một dòng sai chỉ chặn dòng đó (docs/PLAN.md mục 6.2).
 *
 * @phpstan-type Row array{type: string, key: string, result: string, message: string|null, id: int|null, before: array<string, mixed>|null, action: string}
 */
abstract class BatchWriter
{
    /**
     * @param  ApiToken|null  $token  null: người dùng làm trên web
     * @param  array<string, mixed>  $payload
     * @param  callable(IngestBatch): list<Row>  $write
     * @return array{batch: IngestBatch|null, replayed: bool} batch null khi không có gì thay đổi
     */
    protected function batch(Project $project, ?ApiToken $token, User $owner, string $kind, array $payload, string $source, ?string $model, ?string $key, callable $write): array
    {
        $hash = hash('sha256', (string) json_encode($payload));

        if ($token !== null && $key !== null && $old = PushService::replay($token, $key, $hash)) {
            return ['batch' => $old['batch'], 'replayed' => true];
        }

        $origin = new Origin($source, $token, PushService::label($token?->agent, 50), PushService::label($model, 100), $key, $hash);

        try {
            $batch = DB::transaction(function () use ($project, $owner, $kind, $origin, $write): ?IngestBatch {
                $batch = IngestBatch::create([...$origin->batchAttributes(), 'project_id' => $project->id, 'user_id' => $owner->id, 'kind' => $kind, 'status' => 'applied']);
                $rows = $write($batch);
                $stats = [...['created' => 0, 'updated' => 0, 'unchanged' => 0, 'blocked' => 0], ...array_count_values(array_column($rows, 'result'))];

                if ($stats['unchanged'] === count($rows) && ! $origin->keepsEmptyBatch()) {
                    $batch->delete();

                    return null;
                }

                foreach ($rows as $i => $row) {
                    $batch->items()->create([
                        'row_no' => $i + 1, 'entity_type' => $row['type'], 'entity_key' => $row['key'], 'entity_id' => $row['id'],
                        'action' => $row['action'], 'result' => $row['result'], 'before' => $row['before'], 'message' => $row['message'],
                    ]);
                }

                $batch->update(['row_count' => count($rows), 'stats' => $stats, 'status' => $stats['blocked'] === count($rows) ? 'blocked' : 'applied']);
                activity('ingest')->causedBy($owner)->performedOn($batch)->event('batch_applied')
                    ->withProperties([...array_filter(['agent' => $batch->agent, 'model' => $batch->model]), ...$stats])->log('batch_applied');

                return $batch;
            });
        } catch (UniqueConstraintViolationException $e) {
            $old = $token !== null && $key !== null ? PushService::replay($token, $key, $hash) : null;

            return $old !== null ? ['batch' => $old['batch'], 'replayed' => true] : throw $e;
        }

        return ['batch' => $batch, 'replayed' => false];
    }

    /**
     * Ghi một dòng trong điểm lưu riêng: dòng hỏng thì chỉ dòng đó quay lại.
     *
     * @param  Closure(): array<string, mixed>  $write
     * @return Row
     */
    protected function row(string $type, string $key, string $action, Closure $write): array
    {
        $row = ['type' => $type, 'key' => $key, 'action' => $action, 'result' => 'blocked', 'message' => null, 'id' => null, 'before' => null];

        try {
            /** @var Row */
            return [...$row, ...DB::transaction($write)];
        } catch (ValidationException $e) {
            return [...$row, 'message' => mb_substr((string) collect($e->errors())->flatten()->first(), 0, 255)];
        }
    }

    /**
     * Kiểm một dòng máy gửi: đúng là object, không có trường lạ (gõ sai tên trường thì báo, không âm thầm bỏ qua).
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    protected function object(mixed $row, array $fields): array
    {
        if (! is_array($row) || ($row !== [] && array_is_list($row))) {
            throw ValidationException::withMessages(['row' => Message::get('not_object')]);
        }

        $unknown = array_diff(array_map(strval(...), array_keys($row)), $fields);

        if ($unknown !== []) {
            throw ValidationException::withMessages(['row' => Message::get('unknown_field', ['fields' => mb_substr(implode(', ', $unknown), 0, 100)])]);
        }

        // như REST: ô để trống là null, không thì agent gửi "" cho trường chọn sẽ lỗi kiểu dữ liệu
        return array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $row);
    }

    /** @param  array<int|string, mixed>  $texts */
    protected function clean(array $texts): void
    {
        if ($problem = TicketText::problem($texts)) {
            throw ValidationException::withMessages(['text' => $problem]);
        }
    }

    protected function allow(bool $allowed, string $permission): void
    {
        if (! $allowed) {
            throw ValidationException::withMessages(['permission' => Message::get('denied', ['permission' => __('perm.'.$permission)])]);
        }
    }

    /** @param  array<string, string|int>  $with */
    protected function fail(string $key, array $with = []): never
    {
        throw ValidationException::withMessages(['row' => __($key, $with)]);
    }
}
