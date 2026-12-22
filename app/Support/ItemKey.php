<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Routing\Route;

/**
 * Mã hiện trên địa chỉ trang (người dùng yêu cầu 22-12-2026: "Lấy luôn mã của ticket làm định danh", trang một mục dùng số ít):
 * /projects/CRM/ticket/CRM-29 · /run/CRM-R4 · /automation/CRM-A12 · /job/CRM-J5. Trang danh sách giữ số nhiều (/tickets, /runs, /jobs).
 * Địa chỉ cũ (chỉ có số, hoặc /tickets/…) vẫn mở được và tự chuyển sang địa chỉ mới (CanonicalItemKey).
 */
final class ItemKey
{
    /** Đoạn đường dẫn => chữ đứng trước số trong mã */
    public const LETTERS = ['ticket' => '', 'run' => 'R', 'automation' => 'A', 'job' => 'J'];

    /** Đoạn đường dẫn cũ => đoạn mới */
    public const LEGACY = ['tickets' => 'ticket', 'runs' => 'run', 'jobs' => 'job'];

    /** Ràng buộc của tham số {number} trên route: số, hoặc mã đầy đủ */
    public const PATTERN = '(?:[A-Z][A-Z0-9]*-[RAJ]?)?[0-9]+';

    /** Loại mục của route: ticket, run, automation, job; null nếu route không thuộc bốn loại này */
    public static function family(Route $route): ?string
    {
        $segment = self::segment($route);

        return $segment === null ? null : (self::LEGACY[$segment] ?? $segment);
    }

    /** Đoạn đứng trước {number} trên route, kể cả dạng cũ */
    public static function segment(Route $route): ?string
    {
        return preg_match('#(?:^|/)(tickets?|runs?|automation|jobs?)/\{number\}#', $route->uri(), $m) ? $m[1] : null;
    }

    /** Mã dự án của route, khi đã hay chưa đổi sang model */
    public static function project(Route $route): ?string
    {
        $project = $route->parameter('project');

        return $project instanceof Project ? $project->code : (is_string($project) ? $project : null);
    }

    /**
     * "CRM-29" hay "29" → 29. Mã của dự án khác, hoặc sai loại (CRM-R4 trên đường dẫn ticket) thì null.
     */
    public static function number(string $value, Route $route): ?int
    {
        if (ctype_digit($value)) {
            return (int) $value;
        }

        $family = self::family($route);
        $code = self::project($route);

        return $family !== null && $code !== null && preg_match('/^'.preg_quote($code, '/').'-'.self::LETTERS[$family].'([0-9]+)$/', $value, $m)
            ? (int) $m[1] : null;
    }

    public static function key(string $code, string $family, int $number): string
    {
        return "{$code}-".self::LETTERS[$family].$number;
    }
}
