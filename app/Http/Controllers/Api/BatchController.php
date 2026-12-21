<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PushRequest;
use App\Ingest\PushService;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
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
            return response()->json(['data' => [
                'batch' => null, 'status' => 'unchanged', 'stats' => $report['stats'], 'errors' => $report['errors'],
                'results' => array_map(fn ($row) => [
                    'type' => $row['type'], 'key' => $row['key'], 'row' => $row['line'], 'result' => $row['result'], 'version' => null, 'message' => $row['message'],
                ], $report['rows']),
            ]]);
        }

        // 202: đã nhận nhưng chưa ghi, chờ người duyệt
        return response()->json(
            ['data' => $this->props($batch), 'meta' => ['replayed' => $replayed]],
            $batch->status === 'pending_review' ? 202 : 200,
        );
    }

    /** Kết quả một lô của chính token này, để hỏi lại lô đang chờ duyệt */
    public function show(Request $request, Project $project, string $code): JsonResponse
    {
        $batch = IngestBatch::query()->where('project_id', $project->id)->where('token_id', $request->user()->currentAccessToken()->id)
            ->where('code', $code)->firstOrFail();

        return response()->json(['data' => $this->props($batch)]);
    }

    /** @return array<string, mixed> */
    private function props(IngestBatch $batch): array
    {
        return [
            'batch' => $batch->code,
            'status' => $batch->status,
            'review_reason' => $batch->review_reason,
            'stats' => $batch->stats ?? [],
            'errors' => $batch->messages ?? [],
            'results' => $batch->items()->orderBy('id')->get()->map(fn (IngestBatchItem $i) => [
                'type' => $i->entity_type, 'key' => $i->entity_key, 'row' => $i->row_no, 'result' => $i->result,
                'version' => $i->version_after, 'message' => $i->message,
            ])->all(),
        ];
    }
}
