<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ảnh chụp nội dung tại một phiên bản; chỉ thêm, không sửa.
 *
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property list<string>|null $changed_fields
 * @property string $change_source
 * @property CarbonInterface|null $created_at
 */
#[Fillable(['project_document_id', 'version', 'snapshot', 'changed_fields', 'change_source', 'ingest_batch_id', 'created_by', 'created_at'])]
class ProjectDocumentVersion extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'changed_fields' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
