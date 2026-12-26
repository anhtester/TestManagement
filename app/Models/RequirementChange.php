<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một dòng "Nhật ký Thay đổi" trong tài liệu requirement của module: ngày nào, vì sao, REQ nào đổi, TC nào phải xử lý.
 * Là bản ghi do tài liệu cung cấp, không phải audit log của hệ thống.
 *
 * @property int $id
 * @property int $project_id
 * @property int $module_id
 * @property CarbonInterface $changed_on
 * @property string|null $changed_time giờ ghi trong tài liệu, dạng HH:MM hoặc HH:MM:SS
 * @property CarbonInterface|null $created_at
 * @property string|null $type
 * @property string|null $source
 * @property string|null $affected_requirements
 * @property string|null $affected_test_cases
 * @property string $summary
 * @property string $fingerprint
 * @property int|null $ingest_batch_id
 */
#[Fillable(['project_id', 'module_id', 'changed_on', 'changed_time', 'type', 'source', 'affected_requirements', 'affected_test_cases', 'summary', 'fingerprint', 'ingest_batch_id'])]
class RequirementChange extends Model
{
    /** Các cột sửa được sau khi đã có dòng; những cột còn lại nằm trong vân tay */
    public const EDITABLE = ['changed_time', 'summary', 'affected_test_cases'];

    protected function casts(): array
    {
        return ['changed_on' => 'date'];
    }

    /**
     * Vân tay của một dòng. $occurrence: thứ tự khi nhiều dòng giống hệt nhau ở mọi cột cố định.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fingerprint(array $row, int $occurrence = 0): string
    {
        return hash('sha256', (string) json_encode([$row['changed_on'], $row['type'], $row['source'], $row['affected_requirements'], $occurrence]));
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }
}
