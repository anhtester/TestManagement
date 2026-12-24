<?php

namespace App\Planning;

/**
 * Bộ tiêu chí exit: bảy tiêu chí mặc định của repo skills (skills-test-summary-reporter, mục "Tiêu chí Exit") có ngưỡng chỉnh
 * được, cộng tiêu chí riêng của dự án do người chấm. Chốt trước khi chạy; số thực tế tính ở App\Reports\ReleaseReport.
 *
 * @phpstan-type Criterion array{id: string, on: bool, threshold: float|null, text: string|null}
 */
class ExitCriteria
{
    /** id => [ngưỡng mặc định, max: thực tế không được vượt | min: phải đạt ít nhất, đơn vị] */
    public const DEFAULTS = [
        'critical_bugs' => [0, 'max', 'count'],
        'major_bugs' => [0, 'max', 'count'],
        'high_pass' => [95, 'min', 'percent'],
        'pass' => [90, 'min', 'percent'],
        'blocked' => [5, 'max', 'percent'],
        'critical_requirements' => [100, 'min', 'percent'],
        'units_run' => [100, 'min', 'percent'],
    ];

    public const MAX_CUSTOM = 20;

    /** @return list<Criterion> */
    public static function defaults(): array
    {
        return array_map(fn (string $id, array $d) => ['id' => $id, 'on' => true, 'threshold' => (float) $d[0], 'text' => null], array_keys(self::DEFAULTS), self::DEFAULTS);
    }

    /**
     * Quy tắc kiểm một danh sách tiêu chí gửi từ form.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'criteria' => ['required', 'array', 'list', 'max:'.(count(self::DEFAULTS) + self::MAX_CUSTOM)],
            'criteria.*.id' => ['required', 'string', 'max:30'],
            'criteria.*.on' => ['required', 'boolean'],
            'criteria.*.threshold' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'criteria.*.text' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Đưa danh sách về đúng thứ tự: đủ bảy tiêu chí mặc định, rồi tới tiêu chí riêng (id c1, c2… giữ nguyên để ngoại lệ đã
     * duyệt không lạc sang tiêu chí khác).
     *
     * @param  list<array<string, mixed>>  $given
     * @param  list<string>  $used  id đã từng có kết luận hay ngoại lệ: tiêu chí mới không được nhận lại
     * @return list<Criterion>
     */
    public static function normalize(array $given, array $used = []): array
    {
        $byId = array_column($given, null, 'id');
        $out = array_map(function (array $default) use ($byId): array {
            $own = $byId[$default['id']] ?? null;
            $limit = self::DEFAULTS[$default['id']][2] === 'percent' ? 100 : 1000;

            return $own === null ? $default : [...$default, 'on' => (bool) $own['on'], 'threshold' => (float) min($limit, (float) ($own['threshold'] ?? $default['threshold']))];
        }, self::defaults());
        $custom = array_filter($given, fn (array $c) => ! isset(self::DEFAULTS[$c['id']]) && trim((string) ($c['text'] ?? '')) !== '');
        $taken = array_map(fn (string $id) => (int) substr($id, 1), preg_grep('/^c\d{1,6}$/', [...$used, ...array_map(fn (array $c) => (string) $c['id'], $custom)]) ?: []);
        $next = max([0, ...$taken]);
        $seen = [];

        foreach ($custom as $c) {
            $id = preg_match('/^c\d{1,6}$/', (string) $c['id']) && ! isset($seen[$c['id']]) ? (string) $c['id'] : 'c'.(++$next);
            $seen[$id] = true;
            $out[] = ['id' => $id, 'on' => true, 'threshold' => null, 'text' => trim((string) $c['text'])];
        }

        return $out;
    }
}
