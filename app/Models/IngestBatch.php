<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lô ghi (docs/PLAN.md mục 5.4): một lần tải file Markdown / Excel hoặc một lần gọi API / MCP.
 * Ghi thường ghi thẳng, hoàn tác được cả lô; thao tác nguy hiểm vào hàng chờ duyệt (trừ token tin cậy).
 *
 * @property int $id
 * @property string $code
 * @property int $project_id
 * @property int|null $user_id
 * @property string $source
 * @property string $kind
 * @property string|null $file_name
 * @property string|null $platform
 * @property int $row_count
 * @property array<string, int>|null $stats
 * @property list<string>|null $messages
 * @property string $status
 * @property CarbonInterface|null $reverted_at
 * @property CarbonInterface|null $created_at
 */
#[Fillable([
    'project_id', 'module_id', 'source', 'kind', 'token_id', 'user_id', 'agent', 'model', 'idempotency_key',
    'payload_hash', 'file_name', 'platform', 'row_count', 'stats', 'messages', 'status', 'review_reason',
    'reverted_by', 'reverted_at',
])]
class IngestBatch extends Model
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['code'];
    }

    protected function casts(): array
    {
        return ['stats' => 'array', 'messages' => 'array', 'reviewed_at' => 'datetime', 'reverted_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function revertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

    /** @return HasMany<IngestBatchItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(IngestBatchItem::class);
    }
}
