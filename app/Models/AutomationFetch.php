<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một lượt chạy trên GitHub đã xét: đã lấy, đã có sẵn, bỏ qua hay lỗi, để không lấy lại và để người dùng biết vì sao.
 *
 * @property int $id
 * @property int $automation_source_id
 * @property int $run_id
 * @property int $attempt
 * @property string $title
 * @property string|null $branch
 * @property string|null $conclusion
 * @property string $url
 * @property CarbonInterface $ran_at
 * @property string $status
 * @property string|null $reason
 * @property string|null $message
 * @property int|null $automation_run_id
 * @property int $kept
 * @property int $dropped
 * @property AutomationRun|null $run
 */
#[Fillable(['automation_source_id', 'run_id', 'attempt', 'title', 'branch', 'conclusion', 'url', 'ran_at', 'status', 'reason', 'message', 'automation_run_id', 'kept', 'dropped'])]
class AutomationFetch extends Model
{
    protected function casts(): array
    {
        return ['run_id' => 'integer', 'attempt' => 'integer', 'ran_at' => 'datetime'];
    }

    /** @return BelongsTo<AutomationRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AutomationRun::class, 'automation_run_id');
    }
}
