<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Một dòng của lô ghi: thực thể nào, làm gì, kết quả, phiên bản trước / sau (để hoàn tác).
 *
 * @property int $ingest_batch_id
 * @property int $row_no
 * @property string $entity_type
 * @property string $entity_key
 * @property int|null $entity_id
 * @property string $result
 * @property int|null $version_before
 * @property int|null $version_after
 * @property string|null $message
 * @property array<string, mixed>|null $before
 */
#[Fillable(['ingest_batch_id', 'row_no', 'entity_type', 'entity_key', 'entity_id', 'action', 'result', 'version_before', 'version_after', 'message', 'before'])]
class IngestBatchItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['before' => 'array'];
    }

    /** Mục nằm trong thùng rác vì lô tạo ra nó đã bị hoàn tác, không phải vì có người xoá: nhập lại thì được lấy ra. */
    public static function wasReverted(string $type, int $id, ?CarbonInterface $deletedAt): bool
    {
        if ($deletedAt === null) {
            return false;
        }

        // mục bị xoá cùng lúc một lô của nó được hoàn tác (không nhất thiết lô mới nhất: hoàn tác lô sau rồi lô đầu thì lô đầu mới xoá mục).
        // Hoàn tác xong mục vẫn còn, sau đó có người xoá: đó là xoá có chủ ý.
        // chỉ xét các lô sau lần ghi còn hiệu lực cuối cùng: gửi lại sau khi hoàn tác là mục đã sống lại
        $items = self::query()->where('entity_type', $type)->where('entity_id', $id);
        $alive = (int) (clone $items)->where('result', '!=', 'reverted')->max('id');
        $revertedAt = IngestBatch::query()->whereIn('id', $items->where('result', 'reverted')->where('id', '>', $alive)->select('ingest_batch_id'))
            ->max('reverted_at');

        return $revertedAt !== null && $deletedAt->lessThanOrEqualTo(CarbonImmutable::parse($revertedAt));
    }
}
