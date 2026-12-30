<?php

namespace App\Models;

use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\ReviewStatus;
use App\Enums\RiskLevel;
use App\Models\Concerns\HasTrash;
use App\Models\Concerns\HasVersions;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Một dòng bảng test case của repo skills (13 cột). TC ID duy nhất trong project, không bao giờ cấp lại,
 * và chính là testId của script automation.
 *
 * @property int $id
 * @property int $project_id
 * @property int $module_id
 * @property string $tc_id
 * @property Platform $platform
 * @property string|null $group_code
 * @property string|null $group_name
 * @property list<string>|null $req_ids
 * @property RiskLevel|null $risk_level
 * @property Priority|null $priority
 * @property Automation|null $automation
 * @property list<string>|null $tags
 * @property ReviewStatus $review_status
 * @property int|null $reviewed_by
 * @property CarbonInterface|null $reviewed_at
 * @property int|null $approved_version
 * @property string|null $review_note
 * @property bool $is_deprecated
 * @property array<string, string>|null $extra cột tài liệu có mà hệ thống chưa biết
 * @property int $version
 * @property string|null $scenario
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable([
    'project_id', 'module_id', 'tc_id', 'platform', 'group_code', 'group_name',
    'req_ids', 'risk_level', 'scenario', 'pre_condition', 'steps', 'test_data', 'expected_result',
    'priority', 'automation', 'auto_type', 'tags', 'round', 'review_status', 'is_deprecated', 'source_file', 'extra',
])]
class TestCase extends Model
{
    use HasTrash, HasVersions, LogsActivity;

    public const VERSIONED_FIELDS = [
        'tc_id', 'platform', 'group_code', 'group_name', 'req_ids', 'risk_level', 'scenario', 'pre_condition',
        'steps', 'test_data', 'expected_result', 'priority', 'automation', 'auto_type', 'tags', 'round', 'is_deprecated', 'extra',
    ];

    /** Đổi các trường này là đổi điều người duyệt đã đọc; đổi tag, priority, nhóm, vòng thì không phải duyệt lại */
    public const REVIEWED_FIELDS = ['req_ids', 'scenario', 'pre_condition', 'steps', 'test_data', 'expected_result'];

    public const PURGE_KEEP = ['tc_id', 'platform', 'is_deprecated'];

    /** Có sẵn ngay khi tạo, để phiên bản đầu tiên ghi đủ giá trị và hoàn tác về được */
    protected $attributes = ['is_deprecated' => false, 'review_status' => 'draft'];

    protected function casts(): array
    {
        return [
            'platform' => Platform::class,
            'risk_level' => RiskLevel::class,
            'priority' => Priority::class,
            'automation' => Automation::class,
            'review_status' => ReviewStatus::class,
            'req_ids' => 'array',
            'tags' => 'array',
            'extra' => 'array',
            'is_deprecated' => 'boolean',
            'reviewed_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    /** Tag ngừng dùng của repo skills; gõ @deprecated hay @Deprecated đều là nó */
    public static function isDeprecatedTag(string $tag): bool
    {
        return strcasecmp($tag, '@Deprecated') === 0;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['tc_id', 'version', 'review_status', 'review_note', 'is_deprecated', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('test_case');
    }

    /**
     * Test case đã duyệt mà AI, file hay người sửa nội dung thì phải duyệt lại; hoàn tác về đúng bản đã duyệt thì thôi.
     *
     * @param  list<string>  $changed
     */
    protected function contentChanged(array $changed): void
    {
        if (array_intersect(self::REVIEWED_FIELDS, $changed) === []) {
            return;
        }

        if ($this->review_status === ReviewStatus::Approved) {
            $this->review_status = ReviewStatus::InReview;
            $this->approved_version ??= $this->version; // duyệt từ trước khi hệ thống ghi phiên bản được duyệt
        } elseif ($this->review_status === ReviewStatus::InReview && $this->approved_version !== null) {
            $approved = $this->versions()->where('version', $this->approved_version)->first();

            if ($approved !== null && $this->matchesSnapshot($this->only(self::REVIEWED_FIELDS), $approved->snapshot)) {
                $this->review_status = ReviewStatus::Approved;
            }
        }
    }

    /** Người duyệt đổi trạng thái; trả về nháp thì nên nói lý do để người viết hoặc AI biết sửa gì. */
    public function review(ReviewStatus $status, User $user, ?string $note = null): void
    {
        $this->forceFill([
            'review_status' => $status, 'review_note' => $status === ReviewStatus::Draft ? $note : null,
            'reviewed_by' => $user->id, 'reviewed_at' => now(),
            ...($status === ReviewStatus::Approved ? ['approved_version' => $this->version] : []),
        ])->save();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsToMany<Requirement, $this> */
    public function requirements(): BelongsToMany
    {
        return $this->belongsToMany(Requirement::class);
    }

    /** @return HasMany<TestCaseVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(TestCaseVersion::class)->orderByDesc('version');
    }

    /** Đã có lần chạy hoặc bug: chỉ được chuyển Deprecated, không xoá (docs/PLAN.md mục 11.1, câu 1) */
    public function isUsed(): bool
    {
        return TestResult::query()->where('test_case_id', $this->id)->whereHas('run')->exists()
            || BugDetail::query()->where('test_case_id', $this->id)->exists();
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
