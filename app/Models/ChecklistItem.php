<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Một mục của checklist. Mã mục CL-smoke_20261014-03 không phải TC ID và không thay TC ID.
 *
 * @property int $id
 * @property int $checklist_id
 * @property int $no
 * @property string|null $group_name
 * @property string $title
 * @property string|null $expected
 * @property string|null $priority
 * @property string|null $module_prefix
 * @property list<string>|null $req_ids
 * @property list<string>|null $tc_ids
 */
#[Fillable(['checklist_id', 'no', 'group_name', 'title', 'expected', 'priority', 'module_prefix', 'req_ids', 'tc_ids'])]
class ChecklistItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['req_ids' => 'array', 'tc_ids' => 'array'];
    }
}
