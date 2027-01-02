<?php

namespace App\Models;

use App\WorkItems\Statuses;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Project = một hệ thống / namespace `_<hệ-thống>` của repo skills. code là tiền tố hệ thống trong TC ID (CRM, BK).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $namespace
 * @property string|null $description
 * @property array<string, int>|null $review_limits ngưỡng chờ duyệt riêng, null = mức chung (ReviewLimits)
 * @property string|null $bug_priority priority của bug mới, null = theo test case (BugDefaults)
 * @property bool $bug_auto_assign module chưa đặt người nhận bug thì hệ thống tự chọn
 * @property string $runner_mode AI chạy bằng tài khoản nào: any | own | shared (Runner::MODES)
 */
#[Fillable(['code', 'name', 'namespace', 'description', 'review_limits', 'bug_priority', 'bug_auto_assign', 'runner_mode', 'created_by'])]
class Project extends Model
{
    use LogsActivity, SoftDeletes;

    protected $attributes = ['runner_mode' => 'any'];

    protected static function booted(): void
    {
        // bộ trạng thái ticket mặc định; dự án tự đổi trên Kanban
        static::created(fn (Project $project) => Statuses::seed($project));
    }

    protected function casts(): array
    {
        return ['review_limits' => 'array', 'bug_auto_assign' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()->useLogName('project');
    }

    /** @return HasMany<TicketStatus, $this> */
    public function ticketStatuses(): HasMany
    {
        return $this->hasMany(TicketStatus::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<TicketType, $this> */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Module, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)->orderBy('prefix');
    }

    /** @return HasMany<Requirement, $this> */
    public function requirements(): HasMany
    {
        return $this->hasMany(Requirement::class);
    }

    /** @return HasMany<TestCase, $this> */
    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class);
    }

    /** @return HasMany<ModuleNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ModuleNote::class);
    }

    /** @return HasMany<ProjectDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ProjectDocument::class);
    }

    /** @return HasMany<RequirementChange, $this> */
    public function requirementChanges(): HasMany
    {
        return $this->hasMany(RequirementChange::class);
    }

    /** @return HasMany<IngestBatch, $this> */
    public function ingestBatches(): HasMany
    {
        return $this->hasMany(IngestBatch::class);
    }

    /** @return HasMany<TestRun, $this> */
    public function testRuns(): HasMany
    {
        return $this->hasMany(TestRun::class);
    }

    /** @return HasMany<WorkItem, $this> */
    public function workItems(): HasMany
    {
        return $this->hasMany(WorkItem::class);
    }

    /**
     * Thành viên và vai trò trong project (bảng model_has_roles, cột project_id).
     *
     * @return Builder<User>
     */
    public function members(): Builder
    {
        return User::query()
            ->join('model_has_roles', function ($join) {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', User::class)
                    ->where('model_has_roles.project_id', $this->id);
            })
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->select('users.*', 'roles.name as project_role');
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @var list<int>|null */
    private ?array $sharedBugSeconds = null;

    /**
     * Giây có từ hai bug chưa có mã BUG_… cùng tạo: mã trong file xuất phải kèm số ticket (BugMarkdown::code). Hỏi một lần cho cả dự án.
     *
     * @return list<int>
     */
    public function sharedBugSeconds(): array
    {
        return $this->sharedBugSeconds ??= array_values(WorkItem::withTrashed()->where('project_id', $this->id)->where('type', 'bug')->whereNull('external_code')->whereNotNull('created_at')
            ->toBase()->groupBy('created_at')->havingRaw('count(*) > 1')->pluck('created_at')->map(fn (string $at): int => now()->parse($at)->getTimestamp())->all());
    }
}
