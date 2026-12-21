<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Một dòng của lô ghi: thực thể nào, làm gì, kết quả, phiên bản trước / sau (để hoàn tác).
 *
 * @property int $ingest_batch_id
 * @property int $row_no
 * @property string $entity_type
 * @property string $entity_key
 * @property int|null $entity_id
 * @property string $result
 * @property int|null $version_before
 * @property int|null $version_after
 * @property string|null $message
 * @property array<string, mixed>|null $before
 */
#[Fillable(['ingest_batch_id', 'row_no', 'entity_type', 'entity_key', 'entity_id', 'action', 'result', 'version_before', 'version_after', 'message', 'before'])]
class IngestBatchItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['before' => 'array'];
    }
}
