<?php

namespace App\Queries;

use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Nhật ký hoạt động của agent: agent nào, model nào, token của ai, đã ghi gì. Đọc từ các lô ghi qua API và MCP
 * (docs/PLAN.md mục 5.4), không lưu bản thứ hai.
 */
class AgentActivity
{
    /** Số mã hiện sẵn ở mỗi lô */
    private const KEYS = 8;

    private CarbonInterface $since;

    /** @param  User|null  $owner  chỉ lấy lô của người này; null: cả dự án */
    public function __construct(private Project $project, private ?User $owner, int $days)
    {
        $this->since = now()->subDays($days);
    }

    /** @return Builder<IngestBatch> */
    private function query(): Builder
    {
        return IngestBatch::query()->where('ingest_batches.project_id', $this->project->id)->whereIn('ingest_batches.source', ['api', 'mcp'])
            ->where('ingest_batches.created_at', '>=', $this->since)->when($this->owner, fn ($q, User $u) => $q->where('ingest_batches.user_id', $u->id));
    }

    /**
     * Mỗi agent một dòng: số lô, số mục đã ghi theo loại, số mục bị chặn, lần cuối làm việc.
     *
     * @return list<array<string, mixed>>
     */
    public function summary(): array
    {
        $agents = $written = $blocked = $reverted = [];

        foreach ($this->query()->toBase()->groupBy('agent')->select(['agent', DB::raw('count(*) as batches'), DB::raw('max(created_at) as last_at')])->get() as $row) {
            $agents[$row->agent ?? ''] = [
                'agent' => $row->agent ?? '', 'batches' => (int) $row->batches, 'last_at' => (string) now()->parse($row->last_at)->toIso8601String(),
            ];
        }

        $items = $this->query()->toBase()->join('ingest_batch_items as i', 'i.ingest_batch_id', '=', 'ingest_batches.id')
            ->groupBy('agent', 'entity_type', 'result')->select(['agent', 'entity_type', 'result', DB::raw('count(*) as total')])->get();

        foreach ($items as $row) {
            $agent = (string) ($row->agent ?? '');
            $type = (string) $row->entity_type;
            $total = (int) $row->total;

            if ($row->result === 'blocked') {
                $blocked[$agent] = ($blocked[$agent] ?? 0) + $total;
            } elseif (in_array($row->result, ['reverted', 'revert_skipped'], true)) {
                $reverted[$agent] = ($reverted[$agent] ?? 0) + $total;
            } elseif ($row->result !== 'unchanged') {
                $written[$agent][$type] = ($written[$agent][$type] ?? 0) + $total;
            }
        }

        usort($agents, fn (array $a, array $b) => $b['last_at'] <=> $a['last_at']);

        return array_map(fn (array $a) => [
            ...$a, 'written' => (object) ($written[$a['agent']] ?? []), 'blocked' => $blocked[$a['agent']] ?? 0, 'reverted' => $reverted[$a['agent']] ?? 0,
        ], $agents);
    }

    /** @return Builder<IngestBatch> */
    public function batches(string $agent, ?int $job): Builder
    {
        return $this->query()->when($agent !== '', fn ($q) => $q->where('agent', $agent))
            ->when($job !== null, fn ($q) => $q->whereHas('token.job', fn ($w) => $w->where('number', $job)))
            ->with(['user', 'token.job', 'items' => fn ($q) => $q->select(['id', 'ingest_batch_id', 'entity_type', 'entity_key', 'action', 'result'])->orderBy('id')])
            ->latest('ingest_batches.id');
    }

    /** @return array<string, mixed> */
    public static function present(IngestBatch $b): array
    {
        return [
            'code' => $b->code, 'kind' => $b->kind, 'source' => $b->source, 'status' => $b->status, 'agent' => $b->agent, 'model' => $b->model,
            'user' => $b->user?->name, 'token' => $b->token?->name, 'job' => $b->token?->job?->number,
            'stats' => (object) ($b->stats ?? []), 'created_at' => $b->created_at?->toIso8601String(),
            'items' => $b->items->take(self::KEYS)->map(fn (IngestBatchItem $i) => ['type' => $i->entity_type, 'key' => $i->entity_key, 'result' => $i->result])->values(),
            'more' => max(0, $b->items->count() - self::KEYS),
        ];
    }
}
