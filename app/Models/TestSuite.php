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

    public function key(): string
    {
        return $this->name;
    }

    public function displayName(): ?string
    {
        return $this->description;
    }
}
