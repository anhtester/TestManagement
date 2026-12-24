<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Bộ lọc ticket một người lưu trong một dự án; chỉ người đó thấy.
 *
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property string $name
 * @property array<string, string> $filters
 */
#[Fillable(['project_id', 'user_id', 'name', 'filters'])]
class SavedFilter extends Model
{
    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
