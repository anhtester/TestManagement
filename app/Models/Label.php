<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Nhãn ticket của một project. Người có quyền quản lý module tạo, sửa, xoá; ai sửa được ticket thì gắn được nhãn.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property string $color
 */
#[Fillable(['project_id', 'name', 'color'])]
class Label extends Model
{
    /** Tên màu của .pill trong UI Kit; ngoài ra nhận màu tự chọn dạng #RRGGBB */
    public const COLORS = ['blue', 'teal', 'purple', 'indigo', 'pink', 'orange', 'amber', 'red'];

    /** @return BelongsToMany<WorkItem, $this> */
    public function workItems(): BelongsToMany
    {
        return $this->belongsToMany(WorkItem::class, 'work_item_label');
    }
}
