<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Nhãn ticket của một project. Người có quyền quản lý module tạo, sửa, xoá; ai sửa được ticket thì gắn được nhãn.
 *
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property string $color
 * @property int|null $deleted_by
 * @property CarbonInterface|null $deleted_at
 */
#[Fillable(['project_id', 'name', 'color', 'deleted_by'])]
class Label extends Model
{
    use SoftDeletes;

    /** Tên màu của .pill trong UI Kit; ngoài ra nhận màu tự chọn dạng #RRGGBB */
    public const COLORS = ['blue', 'teal', 'purple', 'indigo', 'pink', 'orange', 'amber', 'red'];

    /** @return BelongsToMany<WorkItem, $this> */
    public function workItems(): BelongsToMany
    {
        return $this->belongsToMany(WorkItem::class, 'work_item_label');
    }
}
