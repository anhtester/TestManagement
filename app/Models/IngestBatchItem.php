<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Một dòng của lô ghi: thực thể nào, làm gì, kết quả, phiên bản trước / sau (để hoàn tác). */
#[Fillable(['ingest_batch_id', 'row_no', 'entity_type', 'entity_key', 'entity_id', 'action', 'result', 'version_before', 'version_after', 'message'])]
class IngestBatchItem extends Model
{
    public $timestamps = false;
}
