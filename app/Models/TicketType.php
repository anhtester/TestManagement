<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một loại ticket dự án tự thêm, chạy như Task. Đọc qua App\WorkItems\TicketTypes.
 *
 * @property int $id
 * @property int $project_id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $icon
 * @property string $color
 * @property int $position
 */
#[Fillable(['project_id', 'key', 'name', 'description', 'icon', 'color', 'position'])]
class TicketType extends Model
{
    /** Icon chọn được; hình tương ứng ở resources/js/lib/ticket-icons.ts */
    public const ICONS = [
        'shapes', 'lightbulb', 'wrench', 'hammer', 'palette', 'code', 'database', 'server', 'shield', 'lock', 'rocket', 'package',
        'file-text', 'book-open', 'clipboard-check', 'flask', 'search', 'compass', 'help', 'message', 'phone', 'mail', 'calendar', 'clock',
        'flag', 'star', 'users', 'gauge', 'chart', 'globe', 'smartphone', 'git-branch', 'refresh', 'cloud', 'settings', 'trending-up',
    ];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return array{id: int, key: string, name: string, description: string|null, icon: string, color: string} */
    public function present(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'name' => $this->name, 'description' => $this->description, 'icon' => $this->icon, 'color' => $this->color];
    }
}
