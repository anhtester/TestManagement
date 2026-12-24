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
        $plain = function (mixed $value): mixed {
            // MySQL tự xếp lại khoá của cột JSON nên thứ tự khoá không có nghĩa
            if (is_array($value) && ! array_is_list($value)) {
                ksort($value);
            }

            return $value === '' || $value === [] ? null : $value;
        };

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
     * Bản ghi đang mang bản sửa trên web mà file / API chưa biết (người dùng yêu cầu sửa được trên web, 22-12-2026).
     * So nội dung gửi lên với phiên bản cuối cùng đến từ file / API ("bản gốc"):
     * - keep: nguồn ngoài không đổi gì so với bản gốc → giữ bản sửa trên web, khỏi đè mất;
     * - conflict: nguồn ngoài cũng đổi (hoặc mục tạo trên web chưa từng có trong file mà bị gửi trùng mã) → để người dùng chọn;
     * - null: phiên bản mới nhất không phải sửa trên web, ghi như thường.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function webConflict(array $attributes): ?string
    {
        if (! $this->hasUnpulledWebEdit()) {
            return null;
        }

        $base = $this->fileBase();

        if ($base === null) {
            return 'conflict';
        }

        return $this->matchesSnapshot($attributes, $base) ? 'keep' : 'conflict';
    }

    /** Phiên bản mới nhất là sửa trên web mà file chưa kéo về (tm sync pull ghi pulled_version) */
    public function hasUnpulledWebEdit(): bool
    {
        $latest = $this->versions()->orderByDesc('version')->first(['version', 'change_source', 'snapshot']);

        // hoàn tác đưa về một phiên bản cũ: phiên bản đó là bản sửa trên web chưa kéo thì vẫn phải giữ
        if ($latest?->getAttribute('change_source') === 'revert') {
            $now = (array) $latest->getAttribute('snapshot');
            $latest = $this->versions()->where('change_source', '!=', 'revert')->orderByDesc('version')->get(['version', 'change_source', 'snapshot'])
                ->first(fn ($v) => self::sameValue(array_intersect_key((array) $v->getAttribute('snapshot'), $now), array_intersect_key($now, (array) $v->getAttribute('snapshot'))));
        }

        return $latest?->getAttribute('change_source') === 'web' && (int) $latest->getAttribute('version') > (int) $this->getAttribute('pulled_version');
    }

    /**
     * "Bản gốc" mà file đang mang: phiên bản cuối đến từ file / API, hoặc phiên bản web đã kéo về file. null: mục tạo trên
     * web, chưa từng nằm trong file.
     *
     * @return array<string, mixed>|null
     */
    public function fileBase(): ?array
    {
        $pulled = (int) $this->getAttribute('pulled_version');
        $base = $this->versions()->orderByDesc('version')->get(['version', 'change_source', 'snapshot'])
            ->first(fn ($v) => ! in_array($v->getAttribute('change_source'), ['web', 'revert'], true) || (int) $v->getAttribute('version') <= $pulled);

        return $base === null ? null : (array) $base->getAttribute('snapshot');
    }

    /**
     * Nội dung gửi lên giống một ảnh chụp phiên bản, chỉ xét các trường có gửi.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $snapshot
     */
    public function matchesSnapshot(array $attributes, array $snapshot): bool
    {
        $incoming = (clone $this)->fill($attributes)->versionSnapshot();

        foreach (array_intersect(static::VERSIONED_FIELDS, array_keys($attributes)) as $field) {
            if (! self::sameValue($incoming[$field], $snapshot[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Nội dung vừa đổi, chưa lưu: model nào có việc phải làm theo thì ghi đè.
     *
     * @param  list<string>  $changed
     */
    protected function contentChanged(array $changed): void {}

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

        if (! $creating) {
            $this->contentChanged($changed);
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
