<?php

namespace App\Ingest;

use App\Models\Project;

/**
 * Ngưỡng để một lô của token thường phải chờ duyệt. Mức chung ở config/ingest.php; Project Manager đặt mức riêng cho
 * project ở tab API.
 *
 * @phpstan-type Limits array{updated_rows: int, module_percent: int, module_min_rows: int, deprecated_rows: int}
 */
class ReviewLimits
{
    /** Khoảng giá trị nhận được của từng ngưỡng */
    public const RANGES = [
        'updated_rows' => [1, 100000],
        'module_percent' => [1, 100],
        'module_min_rows' => [1, 10000],
        'deprecated_rows' => [1, 10000],
    ];

    /** @return Limits */
    public static function defaults(): array
    {
        /** @var Limits */
        return array_map(intval(...), config('ingest.review'));
    }

    /** @return Limits */
    public static function for(Project $project): array
    {
        /** @var Limits */
        return array_map(intval(...), [...self::defaults(), ...array_intersect_key($project->review_limits ?? [], self::RANGES)]);
    }
}
