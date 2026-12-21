<?php

namespace App\Mcp\Tools;

use App\Ingest\IngestService;
use App\Ingest\Payload;
use App\Ingest\PushPayload;
use App\Ingest\PushService;
use App\Models\IngestBatch;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;

/**
 * Công cụ ghi: cùng cổng với REST API (PushService), cùng giới hạn tần suất, cùng hàng chờ duyệt.
 *
 * @phpstan-import-type FileReport from IngestService
 */
abstract class TmWriteTool extends TmTool
{
    protected const ABILITY = 'write';

    protected const PERMISSIONS = ['requirement.import'];

    /** Trả chi tiết tối đa chừng này dòng; còn lại xem bằng tm_get_batch */
    private const DETAIL = 50;

    /** Các trường chung của mọi công cụ ghi */
    private const COMMON = ['model', 'idempotency_key'];

    /** @return array<string, Type> */
    protected function common(JsonSchema $schema): array
    {
        return [
            'model' => $schema->string()->description('Name of the AI model making this change, kept in the history.'),
            'idempotency_key' => $schema->string()->description('Unique key for this batch. Sending the same batch again with the same key returns the first result instead of writing twice.'),
        ];
    }

    /** Tên cho module chưa có */
    protected function modules(JsonSchema $schema): Type
    {
        return $schema->array()->items($schema->object([
            'prefix' => $schema->string()->required(), 'name' => $schema->string(), 'folder' => $schema->string(),
        ]))->description('Names for modules that do not exist yet. Optional.');
    }

    /**
     * Ghi các danh sách trong $lists qua cổng chung.
     *
     * @param  list<string>  $lists  tên trường công cụ này nhận
     * @return array<string, mixed>
     */
    protected function push(Request $request, array $lists): array
    {
        $unknown = array_diff(array_keys($request->all()), [...$lists, ...self::COMMON]);
        abort_if($unknown !== [], 422, __('ingest.unknown_field', ['fields' => implode(', ', $unknown)]));

        return $this->pushPayload(
            array_filter(Arr::only($request->all(), [...$lists, 'model']), fn ($value) => $value !== null),
            $this->key($request),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function pushPayload(array $payload, ?string $key): array
    {
        PushPayload::validate($payload, $key);
        $this->throttle();

        return $this->result(app(PushService::class)->push($this->project(), $this->token(), $this->user(), $payload, 'mcp', $key));
    }

    /** Dùng chung bộ đếm với REST API (middleware throttle băm khoá như dưới đây) */
    protected function throttle(): void
    {
        $limiter = RateLimiter::limiter('api-write');

        foreach ($limiter === null ? [] : Arr::wrap($limiter(request())) as $limit) {
            /** @var Limit $limit */
            $key = md5('api-write'.$limit->key);
            abort_if(RateLimiter::tooManyAttempts($key, $limit->maxAttempts), 429, __('mcp.too_many', ['seconds' => RateLimiter::availableIn($key)]));
            RateLimiter::hit($key, $limit->decaySeconds);
        }
    }

    protected function key(Request $request): ?string
    {
        $data = $request->validate(['idempotency_key' => ['nullable', 'string', 'max:100'], 'model' => ['nullable', 'string', 'max:100']]);
        $key = trim((string) ($data['idempotency_key'] ?? ''));

        return $key === '' ? null : $key;
    }

    /**
     * Kết quả gọn cho agent: số đếm, và chỉ những dòng cần để ý khi lô lớn.
     *
     * @param  array{batch: IngestBatch|null, report: FileReport|null, replayed: bool}  $result
     * @return array<string, mixed>
     */
    protected function result(array $result): array
    {
        $data = $result['batch'] !== null ? Payload::batch($result['batch']) : Payload::unchanged((array) $result['report']);

        if (count($data['results']) > self::DETAIL) {
            $blocked = array_filter($data['results'], fn ($row) => $row['result'] === 'blocked');
            $data['results'] = array_slice(array_values($blocked), 0, self::DETAIL);
            $data['results_note'] = 'Only blocked rows are listed here (at most '.self::DETAIL.'). Call tm_get_batch for every row.';
        }

        if ($result['replayed']) {
            $data['replayed'] = true;
        }

        if ($data['status'] === 'pending_review') {
            $data['next'] = 'Nothing has been written yet: a Project Manager must approve this batch on the web. Tell the user, do not send it again, and use tm_get_batch to check later.';
        }

        return array_filter($data, fn ($value) => $value !== null);
    }
}
