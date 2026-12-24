/**
 * Bố cục trang Tổng quan theo ý từng người: widget nào hiện, nằm ở đâu, thứ tự ra sao; thẻ số liệu nào hiện.
 * Lưu ở tài khoản (Preferences 'dashboard'), nên sang máy khác vẫn giữ. Thêm widget: khai ở đây, dựng ở pages/dashboard.tsx,
 * thêm chữ dashboard.widget.<mã>_about.
 */
export const ZONES = ['top', 'left', 'right'] as const;
export const LISTS = [...ZONES, 'hidden'] as const;

export const STATS = [
    'projects',
    'covered',
    'test_cases',
    'automated',
    'pass_rate',
    'untested',
    'runs',
    'open_bugs',
] as const;

export type Zone = (typeof ZONES)[number];
export type List = (typeof LISTS)[number];
export type StatId = (typeof STATS)[number];

const DEFAULT_LISTS = {
    top: ['stats'],
    left: ['my-work', 'by-project', 'recent-runs'],
    right: ['attention', 'bug-months', 'bug-severity', 'milestones'],
    // có sẵn, chưa bật
    hidden: ['results', 'coverage', 'automation'],
} as const;

export type WidgetId = (typeof DEFAULT_LISTS)[List][number];

export type DashboardLayout = Record<List, WidgetId[]> & {
    /** Mọi thẻ số liệu theo thứ tự, kể cả thẻ đang ẩn */
    stats: StatId[];
    stats_hidden: StatId[];
};

export const DEFAULT_LAYOUT: DashboardLayout = {
    top: [...DEFAULT_LISTS.top],
    left: [...DEFAULT_LISTS.left],
    right: [...DEFAULT_LISTS.right],
    hidden: [...DEFAULT_LISTS.hidden],
    stats: [...STATS],
    stats_hidden: [],
};

/** Vùng mặc định của một widget: chỗ nó về khi được thêm lại */
export function homeOf(id: WidgetId): Zone {
    return (
        ZONES.find((z) => DEFAULT_LAYOUT[z].includes(id)) ??
        // widget bật thêm: vào cột phải, cạnh các biểu đồ
        'right'
    );
}

/** Bản lưu có thể cũ hơn bản đang chạy: bỏ mã không còn, mã lặp; widget mới thì vào chỗ mặc định của nó */
export function readLayout(saved: unknown): DashboardLayout {
    if (typeof saved !== 'object' || saved === null) {
        return DEFAULT_LAYOUT;
    }

    const lists = saved as Record<string, unknown>;
    const seen = new Set<string>();
    const take = <T extends string>(name: string, known: readonly T[]): T[] =>
        (Array.isArray(lists[name]) ? lists[name] : []).filter(
            (id): id is T => {
                const ok = known.includes(id as T) && !seen.has(id as string);
                seen.add(id as string);

                return ok;
            },
        );
    const widgets = LISTS.flatMap((l) => DEFAULT_LAYOUT[l]);
    const layout = Object.fromEntries(
        LISTS.map((l) => [l, take(l, widgets)]),
    ) as Record<List, WidgetId[]>;

    for (const list of LISTS) {
        layout[list].push(...DEFAULT_LAYOUT[list].filter((w) => !seen.has(w)));
    }

    seen.clear();
    const stats = take('stats', STATS);

    seen.clear();

    return {
        ...layout,
        stats: [...stats, ...STATS.filter((s) => !stats.includes(s))],
        stats_hidden: take('stats_hidden', STATS),
    };
}

export const listOf = (layout: DashboardLayout, id: WidgetId): List =>
    LISTS.find((l) => layout[l].includes(id)) ?? 'hidden';

/** Đưa widget vào một vùng, đứng ở vị trí index (bỏ trống = cuối vùng) */
export function moveWidget(
    layout: DashboardLayout,
    id: WidgetId,
    to: List,
    index?: number,
): DashboardLayout {
    const next = { ...layout };

    for (const list of LISTS) {
        next[list] = layout[list].filter((w) => w !== id);
    }

    next[to].splice(index ?? next[to].length, 0, id);

    return next;
}

/** Thứ tự khi màn hẹp gộp hai cột làm một: xen kẽ trái, phải, từ trên xuống */
export const stackOrder = (column: 'left' | 'right', index: number): number =>
    index * 2 + (column === 'right' ? 1 : 0);

export const sameLayout = (a: DashboardLayout, b: DashboardLayout): boolean =>
    [...LISTS, 'stats' as const].every((l) => a[l].join() === b[l].join()) &&
    [...a.stats_hidden].sort().join() === [...b.stats_hidden].sort().join();
