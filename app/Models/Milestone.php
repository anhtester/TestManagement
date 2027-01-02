<?php

namespace App\Models;

use App\Models\Concerns\PlanItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Mốc release, kèm test plan của mốc: phạm vi module × nền tảng, tiêu chí exit chốt trước, ngoại lệ, quyết định go / no-go.
 * slug là mã mốc của repo skills (docs/test-plans/test_plan_<slug>.md). Số liệu tính ở App\Reports\ReleaseReport.
 *
 * @property int $id
 * @property int $project_id
 * @property string $slug
 * @property string $name
 * @property string|null $version
 * @property string $status
 * @property CarbonInterface|null $starts_on
 * @property CarbonInterface|null $due_on
 * @property string|null $description
 * @property string|null $objectives
 * @property string|null $out_of_scope
 * @property list<array{module_id: int, platform: string}>|null $scope
 * @property list<array<string, mixed>>|null $criteria
 * @property CarbonInterface|null $criteria_changed_at
 * @property array<string, array<string, mixed>>|null $verdicts
 * @property string|null $decision
 * @property string|null $decision_note
 * @property int|null $decided_by
 * @property CarbonInterface|null $decided_at
 * @property array<string, mixed>|null $decision_snapshot
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable(['project_id', 'slug', 'name', 'version', 'status', 'starts_on', 'due_on', 'description', 'objectives', 'out_of_scope', 'scope', 'criteria'])]
class Milestone extends Model
{
    use LogsActivity, PlanItem {
        PlanItem::purge as private purgeContent;
    }

    public const STATUSES = ['planned', 'active', 'done'];

    public const DECISIONS = ['go', 'conditional', 'no_go'];

    public const VERSIONED_FIELDS = ['version', 'description', 'objectives', 'out_of_scope', 'scope', 'criteria', 'verdicts', 'decision_note', 'decision_snapshot'];

    public const PURGE_KEEP = ['slug', 'name', 'status', 'decision'];

    protected $attributes = ['status' => 'planned'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'due_on' => 'date', 'scope' => 'array', 'criteria' => 'array', 'criteria_changed_at' => 'datetime',
            'verdicts' => 'array', 'decided_at' => 'datetime', 'decision_snapshot' => 'array', 'purged_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'slug', 'version', 'status', 'starts_on', 'due_on', 'decision', 'decision_note', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('milestone');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Xoá vĩnh viễn thì lần chạy, checklist, ticket không còn thuộc mốc nào; còn trong thùng rác thì vẫn giữ để phục hồi */
    public function purge(): void
    {
        $this->purgeContent();

        foreach (['test_runs', 'automation_runs', 'checklist_runs', 'work_items'] as $table) {
            DB::table($table)->where('milestone_id', $this->id)->update(['milestone_id' => null]);
        }
    }

    public function key(): string
    {
        return $this->slug;
    }

    public function displayName(): string
    {
        return $this->name;
    }
}
