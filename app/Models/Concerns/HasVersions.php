<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Lịch sử phiên bản (hợp đồng repo skills: nhập lại = phiên bản mới, không tạo bản ghi mới).
 * Model khai VERSIONED_FIELDS và quan hệ versions(); gọi applyVersioned() thay cho fill()+save().
 *
 * @mixin Model
 */
trait HasVersions
{
    /** @return array<string, mixed> */
    public function versionSnapshot(): array
    {
        $snapshot = [];

        foreach (static::VERSIONED_FIELDS as $field) {
            $snapshot[$field] = $this->getAttribute($field);
        }

        return $snapshot;
    }

    /** Trống là trống: null, chuỗi rỗng và danh sách rỗng không tính là khác nhau, để file và API không đánh nhau */
    private static function sameValue(mixed $a, mixed $b): bool
    {
        $plain = fn (mixed $value): mixed => $value === '' || $value === [] ? null : $value;

        return json_encode($plain($a)) === json_encode($plain($b));
    }

    /**
     * Các trường sẽ đổi nếu gán $attributes; không đụng tới bản ghi.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function changedBy(array $attributes): array
    {
        $before = $this->versionSnapshot();
        $after = (clone $this)->fill($attributes)->versionSnapshot();

        return array_values(array_filter(static::VERSIONED_FIELDS, fn ($f) => ! self::sameValue($after[$f], $before[$f])));
    }

    /**
     * Gán nội dung mới; có thay đổi thì tăng phiên bản và lưu ảnh chụp. Trả về: created | updated | unchanged.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function applyVersioned(array $attributes, string $source, ?User $user = null, ?int $batchId = null): string
    {
        $creating = ! $this->exists;
        $before = $creating ? [] : $this->versionSnapshot();

        $this->fill($attributes);
        $after = $this->versionSnapshot();
        $changed = $creating ? array_keys($after) : array_keys(array_filter(
            $after,
            fn ($v, $k) => ! self::sameValue($v, $before[$k] ?? null),
            ARRAY_FILTER_USE_BOTH,
        ));

        if (! $creating && $changed === []) {
            return 'unchanged';
        }

        $this->version = $creating ? 1 : $this->version + 1;
        $this->updated_by = $user?->id;

        if ($creating) {
            $this->created_by = $user?->id;
        }

        $this->save();

        $this->versions()->create([
            'version' => $this->version,
            'snapshot' => $after,
            'changed_fields' => $creating ? null : $changed,
            'change_source' => $source,
            'ingest_batch_id' => $batchId,
            'created_by' => $user?->id,
            'created_at' => now(),
        ]);

        return $creating ? 'created' : 'updated';
    }
}
