<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

/**
 * File đính kèm (ticket, comment). File nằm ngoài webroot; mở qua route có ký, có hạn, và kiểm tra người mở có trong project.
 *
 * @property int $id
 * @property int $project_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int|null $uploaded_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $deleted_at
 */
#[Fillable(['project_id', 'attachable_type', 'attachable_id', 'path', 'original_name', 'mime', 'size', 'uploaded_by', 'deleted_by'])]
class Attachment extends Model
{
    use SoftDeletes;

    /** Loại xem được ngay trong trình duyệt; còn lại luôn tải về */
    public const INLINE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'video/mp4', 'video/webm'];

    /** File .html đính kèm (ví dụ bug do AI gói cả ảnh, video vào một file): chỉ phục vụ kèm header của HtmlSandbox */
    public const HTML = 'text/html';

    /** Gói trace của Playwright: mở bằng trình xem ở public/trace-viewer */
    public const TRACE = 'application/x-playwright-trace';

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Hạn tới cuối ngày mai: mở ticket cả ngày thì link vẫn dùng được, trình duyệt cache được ảnh */
    public function url(Project $project): string
    {
        return URL::temporarySignedRoute('projects.attachments.show', now()->addDay()->endOfDay(), ['project' => $project->code, 'attachment' => $this->id], false);
    }

    /** @return array<string, mixed> */
    public function present(Project $project, User $viewer, bool $canDelete): array
    {
        return [
            'id' => $this->id, 'name' => $this->original_name, 'size' => $this->size,
            'image' => str_starts_with($this->mime, 'image/') && in_array($this->mime, self::INLINE, true),
            'video' => str_starts_with($this->mime, 'video/') && in_array($this->mime, self::INLINE, true),
            'html' => $this->mime === self::HTML, 'pdf' => $this->mime === 'application/pdf',
            'text' => $this->mime !== self::HTML && preg_match('~^text/|^application/([\w.-]+\+)?(json|xml|x-ndjson|yaml)$~', $this->mime) === 1,
            'trace' => $this->mime === self::TRACE && $viewer->can('viewRuns', $project) ? "/projects/{$project->code}/automation/traces/{$this->id}" : null,
            'url' => $this->url($project), 'can_delete' => $canDelete || $this->uploaded_by === $viewer->id,
        ];
    }
}
