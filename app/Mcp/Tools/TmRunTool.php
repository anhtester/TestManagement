<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Ingest\RunPushService;
use App\Models\IngestBatch;
use App\Models\TestRun;
use Laravel\Mcp\Request;

/** Phần chung của công cụ ghi lần chạy và kết quả. */
abstract class TmRunTool extends TmWriteTool
{
    protected const PERMISSIONS = ['test_run.manage'];

    protected function testRun(Request $request): TestRun
    {
        $key = $request->validate(['run' => ['required', 'string', 'max:120']])['run'];

        $this->ensureJobRun($key);

        return TestRun::query()->forKey($this->project(), $key)->firstOrFail()->setRelation('project', $this->project());
    }

    /**
     * @param  callable(RunPushService, string|null, string|null): array{batch: IngestBatch|null, replayed: bool}  $write
     * @return array<string, mixed>
     */
    protected function write(Request $request, callable $write): array
    {
        $key = $this->key($request);
        $this->throttle();
        $result = $write(app(RunPushService::class), $request->get('model'), $key);

        return $result['batch'] === null ? ['status' => 'unchanged']
            : array_filter([...Payload::batch($result['batch']), 'replayed' => $result['replayed'] ?: null], fn ($value) => $value !== null);
    }
}
