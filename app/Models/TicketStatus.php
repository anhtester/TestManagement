<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một cột Kanban / trạng thái ticket của dự án. Đọc qua App\WorkItems\Statuses.
 *
 * @property int $id
 * @property int $project_id
 * @property string $key
 * @property string|null $name null = tên mặc định theo ngôn ngữ
 * @property string $color
 * @property string $category todo | doing | done
 * @property int $position
 */
#[Fillable(['project_id', 'key', 'name', 'color', 'category', 'position'])]
class TicketStatus extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Tên hiện cho người dùng */
    public function label(): string
    {
        return $this->name ?? __("tickets.status.{$this->key}");
    }

    /** @return array{id: int, key: string, name: string|null, color: string, category: string} */
    public function present(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'name' => $this->name, 'color' => $this->color, 'category' => $this->category];
    }
}
