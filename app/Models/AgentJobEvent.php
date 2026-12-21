<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Một dòng nhật ký chạy của job: agent nói gì, gọi công cụ nào. Giữ có hạn (config runner.event_days); audit log mới là bản giữ mãi.
 *
 * @property int $id
 * @property int $agent_job_id
 * @property int $seq
 * @property string $type
 * @property string $text
 * @property CarbonInterface|null $at
 */
#[Fillable(['agent_job_id', 'seq', 'type', 'text', 'at'])]
class AgentJobEvent extends Model
{
    public const TYPES = ['info', 'text', 'tool', 'error'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }
}
