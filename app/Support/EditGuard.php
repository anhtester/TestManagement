<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Form sửa không đè phần người khác vừa đổi, cho những thứ không có phiên bản (mốc release, change request, bộ test, lần chạy).
 * Trang mở form nhận dấu vết của từng ô (marks), lúc lưu gửi lại kèm tên các ô người dùng đã sửa:
 * - ô không sửa: lấy giá trị đang lưu, dù form còn giữ bản cũ;
 * - ô đã sửa mà giá trị đang lưu khác lúc mở form: không ghi gì, báo ai vừa sửa ô nào.
 */
final class EditGuard
{
    /**
     * @param  array<string, mixed>  $now  ô của form => giá trị đang lưu
     * @return array<string, string>
     */
    public static function marks(array $now): array
    {
        return array_map(fn (mixed $value): string => md5((string) json_encode(self::plain($value))), $now);
    }

    /**
     * Gọi trước khi kiểm dữ liệu, trong cùng giao dịch đã khoá dòng đang sửa. Yêu cầu không gửi dấu vết thì giữ nguyên như cũ.
     *
     * @param  array<string, mixed>  $now  cùng các ô đã đưa cho marks()
     */
    public static function merge(Request $request, array $now, string $key, ?int $editor): void
    {
        $sent = $request->validate([
            'seen' => ['nullable', 'array', 'max:50'], 'seen.*' => ['string', 'max:40'],
            'changed' => ['nullable', 'array', 'max:50'], 'changed.*' => ['string', 'max:60'],
        ]);

        if (! isset($sent['seen'])) {
            return;
        }

        $marks = self::marks($now);
        $changed = array_intersect($sent['changed'] ?? [], array_keys($now));
        $mine = self::marks($request->only($changed));
        $clash = array_filter($changed, fn (string $field): bool => ($sent['seen'][$field] ?? null) !== $marks[$field] && ($mine[$field] ?? null) !== $marks[$field]);

        if ($clash !== []) {
            throw ValidationException::withMessages(['form' => __('assets.changed_since', [
                'key' => $key,
                'name' => User::query()->whereKey($editor)->value('name') ?? __('audit.system'),
                'fields' => implode(', ', array_map(fn (string $field): string => __("audit.field.{$field}"), $clash)),
            ])]);
        }

        $request->merge(array_diff_key($now, array_flip($changed)));
    }

    /** Ô trống là null hay chuỗi rỗng đều như nhau; MySQL tự xếp lại khoá của cột JSON nên thứ tự khoá không có nghĩa */
    private static function plain(mixed $value): mixed
    {
        if (is_array($value)) {
            array_is_list($value) || ksort($value);

            return $value === [] ? null : array_map(self::plain(...), $value);
        }

        return $value === '' ? null : $value;
    }
}
