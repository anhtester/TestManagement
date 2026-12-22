<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Ingest\PlanPushService;
use App\Models\IngestBatch;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;

/** Phần chung của công cụ ghi bộ test, mốc release: cùng giới hạn tần suất và cùng dạng kết quả với TmWriteTool. */
abstract class TmPlanTool extends TmWriteTool
{
    protected const PERMISSIONS = ['plan.manage'];

    /**
     * @param  callable(PlanPushService, array<string, mixed>, string|null, string|null): array{batch: IngestBatch|null, replayed: bool}  $write
     * @return array<string, mixed>
     */
    protected function write(Request $request, callable $write): array
    {
        $key = $this->key($request);
        $this->throttle();
        $fields = array_filter(Arr::except($request->all(), ['model', 'idempotency_key']), fn ($value) => $value !== null);
        $result = $write(app(PlanPushService::class), $fields, $request->get('model'), $key);

        return $result['batch'] === null ? ['status' => 'unchanged']
            : array_filter([...Payload::batch($result['batch']), 'replayed' => $result['replayed'] ?: null], fn ($value) => $value !== null);
    }
}
