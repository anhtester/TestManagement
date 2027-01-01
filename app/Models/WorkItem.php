<?php

namespace App\Models;

use App\Enums\Priority;
use App\Enums\WorkItemType;
use App\Models\Concerns\HasTrash;
use App\Support\SecureUpload;
use App\WorkItems\Statuses;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Ticket: Epic, Story, Task, Subtask, Bug (docs/PLAN.md mục 4.1, 5.1). Story là gốc của requirement.
 * Tạo, sửa, đổi trạng thái đi qua App\Services\WorkItemService.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property WorkItemType $type
 * @property string|null $custom_type khoá loại tự thêm của dự án, chỉ khi type là Task
 * @property int|null $parent_id
 * @property string|null $external_code
 * @property string|null $title
 * @property string|null $description
 * @property string $status khoá trạng thái của dự án (ticket_statuses.key)
 * @property Priority|null $priority
 * @property int|null $module_id
 * @property int|null $assignee_id
 * @property int|null $reporter_id
 * @property CarbonInterface|null $due_date
 * @property int|null $milestone_id
 * @property int $sort_order
 * @property string $source
 * @property int|null $ingest_batch_id
 * @property CarbonInterface|null $resolved_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property int|null $deleted_with_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable([
    'project_id', 'number', 'type', 'custom_type', 'parent_id', 'module_id', 'external_code', 'title', 'description',
    'status', 'priority', 'assignee_id', 'reporter_id', 'due_date', 'milestone_id', 'sort_order', 'source', 'ingest_batch_id',
])]
class WorkItem extends Model
{
    use HasTrash, LogsActivity {
        HasTrash::restoreFromTrash as private restoreOne;
        HasTrash::purge as private purgeOne;
        LogsActivity::buildChanges as private buildFieldChanges;
    }

    public const VERSIONED_FIELDS = ['title', 'description', 'external_code', 'status', 'priority', 'due_date'];

    public const PURGE_KEEP = ['number', 'type', 'custom_type', 'external_code', 'status'];

    /** Khoảng cách giữa hai ticket liền nhau, để kéo thả chỉ phải sửa một dòng */
    public const SORT_STEP = 1000;

    protected $attributes = ['status' => 'todo'];

    protected function casts(): array
    {
        return [
            'type' => WorkItemType::class, 'priority' => Priority::class,
            'due_date' => 'date:Y-m-d', 'resolved_at' => 'datetime', 'purged_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['type', 'custom_type', 'title', 'status', 'priority', 'assignee_id', 'parent_id', 'module_id', 'milestone_id', 'due_date', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('work_item');
    }

    /**
     * Mô tả dài nên nhật ký chỉ ghi là đã đổi, không chép cả bản (docs/PLAN.md mục 9.2).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function buildChanges(string $processingEvent): array
    {
        $changes = $this->buildFieldChanges($processingEvent);

        if ($processingEvent === 'updated' && $this->wasChanged('description')) {
            $changes['attributes']['description_changed'] = true;
        }

        return $changes;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /**
     * Epic, hoặc ticket cha của Subtask. Cha đang ở thùng rác thì coi như không có.
     *
     * @return BelongsTo<WorkItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<WorkItem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('number');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return HasMany<Requirement, $this> */
    public function requirements(): HasMany
    {
        return $this->hasMany(Requirement::class, 'story_id');
    }

    /**
     * Phần riêng của ticket loại Bug
     *
     * @return HasOne<BugDetail, $this>
     */
    public function bug(): HasOne
    {
        return $this->hasOne(BugDetail::class);
    }

    /** @return HasMany<BugRetest, $this> */
    public function retests(): HasMany
    {
        return $this->hasMany(BugRetest::class)->orderByDesc('retested_on')->orderByDesc('id');
    }

    /** @return BelongsToMany<TestCase, $this> */
    public function testCases(): BelongsToMany
    {
        return $this->belongsToMany(TestCase::class, 'work_item_test_case');
    }

    /** @return BelongsToMany<Label, $this> */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'work_item_label')->orderBy('name');
    }

    /** @return BelongsToMany<User, $this> */
    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'work_item_watchers');
    }

    /** @return HasMany<WorkItemComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(WorkItemComment::class);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    /**
     * Issue tương ứng ở Jira, GitLab, GitHub
     *
     * @return HasMany<IssueLink, $this>
     */
    public function issueLinks(): HasMany
    {
        return $this->hasMany(IssueLink::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** @return BelongsTo<IngestBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(IngestBatch::class, 'ingest_batch_id');
    }

    /** Khoá loại dùng ở web, API, MCP: loại tự thêm, không có thì loại sẵn có */
    public function typeKey(): string
    {
        return $this->custom_type ?? $this->type->value;
    }

    public function statuses(): Statuses
    {
        return Statuses::for($this->project);
    }

    /** Đang ở cột nhóm Xong của dự án */
    public function isClosed(): bool
    {
        return $this->statuses()->isClosed($this->status);
    }

    /**
     * @param  Builder<WorkItem>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        Statuses::whereClosed($query, false);
    }

    /**
     * @param  Builder<WorkItem>  $query
     */
    #[Scope]
    protected function closed(Builder $query): void
    {
        Statuses::whereClosed($query);
    }

    public function key(): string
    {
        return $this->project->code.'-'.$this->number;
    }

    /**
     * Tìm theo mã ticket (CRM-12) hoặc mã của repo skills (STORY-LOGIN-01).
     *
     * @param  Builder<static>  $query
     */
    public function scopeForKey(Builder $query, Project $project, string $key): void
    {
        $prefix = $project->code.'-';
        $number = str_starts_with($key, $prefix) ? substr($key, strlen($prefix)) : '';

        $query->where('project_id', $project->id)->where(fn ($q) => $q->where('external_code', $key)
            ->when(ctype_digit($number) && strlen($number) < 10, fn ($w) => $w->orWhere('number', (int) $number)));
    }

    /** Subtask không đứng một mình: vào thùng rác và ra khỏi thùng rác cùng ticket cha. */
    public function trashWithSubtasks(?User $user, ?int $tokenId = null): void
    {
        DB::transaction(function () use ($user, $tokenId): void {
            foreach ($this->children()->where('type', WorkItemType::Subtask)->get() as $subtask) {
                $subtask->deleted_with_id = $this->id;
                $subtask->moveToTrash($user, $tokenId);
            }

            $this->moveToTrash($user, $tokenId);
        });
    }

    /** Ticket cha của Subtask đang nằm ở thùng rác: phải phục hồi cha trước. Cha đã xoá vĩnh viễn thì không còn liên kết này. */
    public function parentInTrash(): ?self
    {
        return $this->type === WorkItemType::Subtask && $this->parent_id !== null ? self::onlyTrashed()->find($this->parent_id) : null;
    }

    public function restoreFromTrash(): bool
    {
        return DB::transaction(function (): bool {
            $this->deleted_with_id = null;

            // ticket cha đã xoá vĩnh viễn: Subtask không đứng một mình nên ra khỏi thùng rác thành Task
            if ($this->type === WorkItemType::Subtask && $this->parent_id === null && $this->purged_at === null) {
                $this->type = WorkItemType::Task;
            }

            if (! $this->restoreOne()) {
                return false;
            }

            foreach (self::onlyTrashed()->where('deleted_with_id', $this->id)->whereNull('purged_at')->get() as $subtask) {
                $subtask->deleted_with_id = null;
                $subtask->restoreOne();
            }

            return true;
        });
    }

    /** Bỏ nội dung, giữ số ticket. Ticket con, requirement chỉ mất liên kết. */
    public function purge(): void
    {
        $files = DB::transaction(function (): array {
            // kể cả đính kèm đang ở thùng rác: xoá mềm thì dòng còn lại mãi, trỏ tới file đã mất
            $attachments = Attachment::withTrashed()->where(fn ($q) => $q->where('attachable_type', self::class)->where('attachable_id', $this->id))
                ->orWhere(fn ($q) => $q->where('attachable_type', WorkItemComment::class)
                    ->whereIn('attachable_id', WorkItemComment::withTrashed()->where('work_item_id', $this->id)->select('id')))->get();
            $files = $attachments->pluck('path')->all();

            Attachment::withTrashed()->whereKey($attachments->modelKeys())->forceDelete();
            WorkItemComment::withTrashed()->where('work_item_id', $this->id)->forceDelete();
            WorkItemLink::query()->where('source_id', $this->id)->orWhere('target_id', $this->id)->delete();
            $this->labels()->detach();
            $this->watchers()->detach();
            $this->testCases()->detach();
            $this->retests()->delete();
            $this->bug()->delete();
            self::withTrashed()->where('parent_id', $this->id)->toBase()->update(['parent_id' => null]);
            Requirement::withTrashed()->where('story_id', $this->id)->toBase()->update(['story_id' => null]);

            $this->forceFill(['parent_id' => null, 'assignee_id' => null, 'reporter_id' => null, 'deleted_with_id' => null]);
            $this->purgeOne();

            return $files;
        });

        foreach ($files as $path) {
            SecureUpload::delete($path);
        }
    }
}
