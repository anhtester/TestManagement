<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PushRequest;
use App\Ingest\ImportFiles;
use App\Ingest\Payload;
use App\Ingest\PushService;
use App\Models\IngestBatch;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REST API ghi: một lần gọi là một lô, trả kết quả từng dòng (docs/PLAN.md mục 6.2, docs/API.md). */
class BatchController extends Controller
{
    public function store(PushRequest $request, Project $project, PushService $push): JsonResponse
    {
        set_time_limit(120);
        ['batch' => $batch, 'report' => $report, 'replayed' => $replayed] = $push->push(
            $project, $request->user()->currentAccessToken(), $request->user(), $request->payload(), 'api', $request->idempotencyKey(),
        );

        // không có gì thay đổi: không để lại lô, vẫn trả kết quả từng dòng
        if ($batch === null) {
            return response()->json(['data' => Payload::unchanged($report)]);
        }

        // 202: đã nhận nhưng chưa ghi, chờ người duyệt
        return response()->json(
            ['data' => Payload::batch($batch), 'meta' => ['replayed' => $replayed]],
            $batch->status === 'pending_review' ? 202 : 200,
        );
    }

    /**
     * Đồng bộ file Markdown của repo skills (lệnh `tm sync push`): gửi nguyên file, server đọc bằng đúng bộ đọc của màn Nhập.
     * Trả số đếm từng file, và các dòng cần để ý.
     */
    public function files(Request $request, Project $project, PushService $push): JsonResponse
    {
        $data = $request->validate([
            ...ImportFiles::rules(), 'dry_run' => ['boolean'], 'agent' => ['nullable', 'string', 'max:50'], 'model' => ['nullable', 'string', 'max:100'],
        ]);
        set_time_limit(300);
        $results = $push->files(
            $project, $request->user()->currentAccessToken(), $request->user(), array_values($data['files']),
            (bool) ($data['dry_run'] ?? false), $data['agent'] ?? null, $data['model'] ?? null,
        );

        return response()->json(['data' => array_map(fn (array $result): array => Payload::file($result, (bool) ($data['dry_run'] ?? false)), $results)]);
    }

    /** Kết quả một lô của chính token này, để hỏi lại lô đang chờ duyệt */
    public function show(Request $request, Project $project, string $code): JsonResponse
    {
        $batch = IngestBatch::query()->where('project_id', $project->id)->where('token_id', $request->user()->currentAccessToken()->id)
            ->where('code', $code)->firstOrFail();

        return response()->json(['data' => Payload::batch($batch)]);
    }
}
