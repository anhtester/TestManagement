<?php

namespace App\Models;

use App\Enums\Platform;
use App\Models\Concerns\PlanItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Bộ test lưu sẵn (regression, smoke…) để tạo lần chạy nhiều lần. Mỗi bộ một nền tảng, như lần chạy.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property Platform $platform
 * @property string|null $description
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable(['project_id', 'name', 'platform', 'description'])]
class TestSuite extends Model
{
    use LogsActivity, PlanItem;

    public const VERSIONED_FIELDS = ['description'];

    public const PURGE_KEEP = ['name', 'platform'];

    protected function casts(): array
    {
        return ['platform' => Platform::class, 'purged_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'platform', 'description', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('test_suite');
    }

    /** @return BelongsToMany<TestCase, $this> */
    public function testCases(): BelongsToMany
    {
        return $this->belongsToMany(TestCase::class);
    }

    /**
     * Test case chạy được của bộ: còn dùng, đúng nền tảng của bộ (test case có thể đã đổi nền tảng sau khi vào bộ).
     *
     * @return BelongsToMany<TestCase, $this>
     */
    public function runnable(): BelongsToMany
    {
        return $this->testCases()->where('test_cases.is_deprecated', false)->where('test_cases.platform', $this->platform);
    }

    /**
     * Mọi test case đang nằm trong bộ, kể cả mục ở thùng rác: phục hồi thì vẫn thuộc bộ.
     *
     * @return list<int>
     */
    public function memberIds(): array
    {
        return array_values($this->testCases()->withTrashed()->pluck('test_cases.id')->map(fn ($id): int => (int) $id)->sort()->values()->all());
    }

    /**
     * Mục trong bộ mà form và agent không thấy để chọn lại (thùng rác, Deprecated, đã đổi nền tảng): ghi lại danh sách thì phải giữ.
     *
     * @return list<int>
     */
    public function hiddenIds(): array
    {
        return array_values(array_diff($this->memberIds(), $this->runnable()->pluck('test_cases.id')->map(fn ($id): int => (int) $id)->all()));
    }

    public function key(): string
    {
        return $this->name;
    }

    /** Số test case trong nhật ký đổi danh sách; quá thì chỉ ghi số lượng */
    public const LOGGED_CASES = 50;

    /**
     * Ghi nhật ký đổi danh sách test case, kèm TC ID để Lịch sử đọc được đã thêm, bỏ những gì.
     *
     * @param  array{attached: array<int|string>, detached: array<int|string>, ...}  $changes  kết quả sync()
     */
    public function logCasesChanged(User $user, array $changes): void
    {
        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return;
        }

        $ids = TestCase::withTrashed()->whereIn('id', [...$changes['attached'], ...$changes['detached']])->pluck('tc_id', 'id');
        $keys = function (array $list) use ($ids): array {
            $out = array_values(array_filter(array_map(fn ($id) => $ids[$id] ?? null, $list)));
            sort($out);

            return array_slice($out, 0, self::LOGGED_CASES);
        };

        activity('test_suite')->causedBy($user)->performedOn($this)->event('suite_cases_changed')->withChanges(['attributes' => array_filter([
            'added' => count($changes['attached']), 'removed' => count($changes['detached']),
            'added_cases' => $keys($changes['attached']), 'removed_cases' => $keys($changes['detached']),
        ], fn ($value) => $value !== [])])->log('suite_cases_changed');
    }

    public function displayName(): ?string
    {
        return $this->description;
    }
}
