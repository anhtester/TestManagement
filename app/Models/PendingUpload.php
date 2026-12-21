<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * File đang tải lên từng khúc (App\TestRuns\UploadService). Khúc đã nhận nằm ngoài webroot, chưa ai mở được.
 *
 * @property string $id
 * @property int $project_id
 * @property int $user_id
 * @property string $name
 * @property int $size
 * @property int $received
 * @property CarbonInterface $expires_at
 */
#[Fillable(['project_id', 'user_id', 'attachable_type', 'attachable_id', 'name', 'size', 'received', 'expires_at'])]
class PendingUpload extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Chỗ giữ các khúc đã nhận, trên đĩa config('uploads.disk') */
    public function path(): string
    {
        return "incoming/{$this->id}";
    }
}
