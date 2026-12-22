<?php

namespace App\Ingest;

use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Requirement;
use App\Models\TestCase;

/**
 * Cấp mã mới khi tạo tay trên web, và báo mã kế tiếp cho agent (API / MCP) trước khi nó sinh mã trong repo skills.
 *
 * Quy ước của repo skills (docs/PLAN.md mục 2):
 * - Số kế tiếp = số lớn nhất của module cộng 1, tính cả mục trong thùng rác và đã xoá vĩnh viễn. Không lấp số trống:
 *   mã không bao giờ được cấp lại.
 * - Dải số dùng chung cho web, mobile, api.
 * - Dạng mã theo mã đang có của module (có hay không mã hệ thống, số chữ số). Module chưa có mục nào: dự án có thư mục
 *   trong repo skills (namespace) thì REQ-<HỆ_THỐNG>-<MODULE>-nn, không thì REQ-<MODULE>-nn. TC luôn <HỆ_THỐNG>_<MODULE>_TC_nnn.
 */
final class IdAllocator
{
    public const KINDS = ['requirement', 'test_case', 'ambiguity', 'risk'];

    /** Mã kế tiếp của module cho một loại */
    public static function next(Module $module, string $kind): string
    {
        $project = $module->project;
        $prefix = $module->prefix;

        if ($kind === 'test_case') {
            $ids = TestCase::withTrashed()->where('project_id', $project->id)->where('module_id', $module->id)->orderBy('id')->pluck('tc_id')->all();
            [$max, $width] = self::highest($ids, '/^'.preg_quote("{$project->code}_{$prefix}_TC_", '/').'(\d+)$/');

            return "{$project->code}_{$prefix}_TC_".str_pad((string) ($max + 1), max(3, $width), '0', STR_PAD_LEFT);
        }

        $head = ['requirement' => 'REQ', 'ambiguity' => 'AMB', 'risk' => 'RISK'][$kind];
        $ids = $kind === 'requirement'
            ? Requirement::withTrashed()->where('project_id', $project->id)->where('module_id', $module->id)->orderBy('id')->pluck('req_id')->all()
            : ModuleNote::withTrashed()->where('project_id', $project->id)->where('module_id', $module->id)->where('kind', $kind)->orderBy('id')->pluck('code')->all();
        $long = "{$head}-{$project->code}-{$prefix}-";
        $short = "{$head}-{$prefix}-";
        [$maxLong, $widthLong, $lastLong] = self::highest($ids, '/^'.preg_quote($long, '/').'(\d+)$/');
        [$maxShort, $widthShort, $lastShort] = self::highest($ids, '/^'.preg_quote($short, '/').'(\d+)$/');

        // module lẫn hai dạng: theo dạng của mục mới nhất
        $useLong = $maxLong === 0 && $maxShort === 0 ? $project->namespace !== null : $lastLong > $lastShort;
        $max = max($maxLong, $maxShort);

        return ($useLong ? $long : $short).str_pad((string) ($max + 1), max(2, $useLong ? $widthLong : $widthShort), '0', STR_PAD_LEFT);
    }

    /** @return array{requirement: string, test_case: string, ambiguity: string, risk: string} */
    public static function all(Module $module): array
    {
        return [
            'requirement' => self::next($module, 'requirement'), 'test_case' => self::next($module, 'test_case'),
            'ambiguity' => self::next($module, 'ambiguity'), 'risk' => self::next($module, 'risk'),
        ];
    }

    /**
     * Số lớn nhất, số chữ số của nó, và vị trí (thứ tự trong danh sách) của mã cuối cùng khớp mẫu.
     *
     * @param  array<mixed>  $ids  cột mã đọc từ database
     * @return array{0: int, 1: int, 2: int}
     */
    private static function highest(array $ids, string $pattern): array
    {
        [$max, $width, $last] = [0, 0, -1];

        foreach (array_values($ids) as $i => $id) {
            if (is_string($id) && preg_match($pattern, $id, $m)) {
                $last = $i;

                if ((int) $m[1] >= $max) {
                    [$max, $width] = [(int) $m[1], strlen($m[1])];
                }
            }
        }

        return [$max, $width, $last];
    }
}
