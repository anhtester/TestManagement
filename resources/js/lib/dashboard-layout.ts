/**
 * Bố cục trang Tổng quan theo ý từng người: nhiều hàng xếp từ trên xuống, mỗi hàng chia 1 đến 4 cột, mỗi ô chứa các widget
 * chồng lên nhau; kèm thẻ số liệu nào hiện. Lưu ở tài khoản (Preferences 'dashboard'), nên sang máy khác vẫn giữ.
 * Thêm widget: khai ở WIDGETS, dựng ở pages/dashboard.tsx, thêm chữ dashboard.about.<mã>.
 */

/** Kiểu chia cột của một hàng: bề rộng từng cột theo tỉ lệ */
export const COLUMNS = {
    one: [1],
    half: [1, 1],
    'wide-left': [2, 1],
    'wide-right': [1, 2],
    center: [1, 2, 1],
    three: [1, 1, 1],
    four: [1, 1, 1, 1],
} as const satisfies Record<string, readonly number[]>;

export type Columns = keyof typeof COLUMNS;
export const COLUMN_KINDS = Object.keys(COLUMNS) as Columns[];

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

export const WIDGETS = [
    'stats',
    'my-work',
    'by-project',
    'recent-runs',
    'attention',
    'bug-months',
    'bug-severity',
    'milestones',
    'calendar',
    'run-results',
    'pass-trend',
    'modules',
    'ticket-types',
    'ticket-priority',
    'results',
    'coverage',
    'automation',
] as const;

export type StatId = (typeof STATS)[number];
export type WidgetId = (typeof WIDGETS)[number];
export type Row = { columns: Columns; cells: WidgetId[][] };

export type DashboardLayout = {
    rows: Row[];
    hidden: WidgetId[];
    /** Mọi thẻ số liệu theo thứ tự, kể cả thẻ đang ẩn */
    stats: StatId[];
    stats_hidden: StatId[];
};

/** Khớp App\Support\Preferences::DASHBOARD_ROWS */
export const MAX_ROWS = 20;

/** Chỗ sẽ thả: vào một ô, thành cột mới của một hàng, thành hàng mới, hoặc ẩn đi */
export type Target =
    | { kind: 'cell'; row: number; cell: number; index: number }
    | { kind: 'column'; row: number; at: number }
    | { kind: 'row'; at: number }
    | { kind: 'hidden' };

const row = (columns: Columns, ...cells: WidgetId[][]): Row => ({
    columns,
    cells,
});

/**
 * Bố cục mặc định, đủ mọi widget (người dùng yêu cầu 25-12-2026: "đẹp mắt và đầy đủ nhất"): số chung, việc cần làm, lịch,
 * rồi tới kết quả chạy, bug, ticket, độ phủ. Các cột cùng hàng cao gần bằng nhau.
 */
export const DEFAULT_LAYOUT: DashboardLayout = {
    rows: [
        row('one', ['stats']),
        row('wide-left', ['my-work'], ['attention', 'coverage']),
        row(
            'wide-left',
            ['calendar'],
            ['milestones', 'ticket-types', 'ticket-priority'],
        ),
        row('half', ['run-results'], ['pass-trend']),
        row('three', ['results'], ['bug-severity'], ['automation']),
        row('half', ['bug-months'], ['modules']),
        row('half', ['by-project'], ['recent-runs']),
    ],
    hidden: [],
    stats: [...STATS],
    stats_hidden: [],
};

/** Đủ số ô theo kiểu chia cột; bớt cột thì widget của cột thừa dồn vào cột cuối còn lại */
function fit(columns: Columns, cells: WidgetId[][]): Row {
    const count = COLUMNS[columns].length;
    const next = Array.from({ length: count }, (_, i) => cells[i] ?? []);

    next[count - 1] = [...next[count - 1], ...cells.slice(count).flat()];

    return { columns, cells: next };
}

const isRow = (value: unknown): value is { columns: Columns; cells: unknown } =>
    typeof value === 'object' &&
    value !== null &&
    'columns' in value &&
    COLUMN_KINDS.includes(value.columns as Columns) &&
    'cells' in value;

/** Bản lưu có thể cũ hơn bản đang chạy: bỏ mã không còn, mã lặp; widget mới thì nằm ở phần đang ẩn */
export function readLayout(saved: unknown): DashboardLayout {
    if (typeof saved !== 'object' || saved === null) {
        return DEFAULT_LAYOUT;
    }

    const data = saved as Record<string, unknown>;
    const pick = <T extends string>(known: readonly T[]) => {
        const seen = new Set<unknown>();

        return (list: unknown): T[] =>
            (Array.isArray(list) ? list : []).filter((id): id is T => {
                const ok = known.includes(id) && !seen.has(id);
                seen.add(id);

                return ok;
            });
    };
    const widgets = pick(WIDGETS);
    const rows = Array.isArray(data.rows)
        ? data.rows
              .filter(isRow)
              .map((r) =>
                  fit(
                      r.columns,
                      Array.isArray(r.cells) ? r.cells.map(widgets) : [],
                  ),
              )
        : // bản lưu đầu tiên chỉ có ba vùng: cả chiều ngang, trái, phải
          [
              fit('one', [widgets(data.top)]),
              fit('half', [widgets(data.left), widgets(data.right)]),
          ];
    const placed = rows.flatMap((r) => r.cells.flat());
    const hidden = widgets(data.hidden);
    const known = [...placed, ...hidden];
    // chưa từng lưu widget nào (bản lưu rỗng): coi như chưa tuỳ chỉnh
    const shown = known.length > 0 ? rows : DEFAULT_LAYOUT.rows;
    const stats = pick(STATS)(data.stats);

    return {
        rows: shown.filter((r) => r.cells.some((c) => c.length > 0)),
        hidden: [
            ...hidden,
            ...WIDGETS.filter(
                (w) =>
                    !hidden.includes(w) &&
                    !shown.some((r) => r.cells.flat().includes(w)),
            ),
        ],
        stats: [...stats, ...STATS.filter((s) => !stats.includes(s))],
        stats_hidden: pick(STATS)(data.stats_hidden),
    };
}

/** Kiểu chia cột khi hàng có thêm một cột */
const WIDER: Record<number, Columns> = { 1: 'half', 2: 'three', 3: 'four' };

export const canAddColumn = (r: Row): boolean => r.cells.length < 4;

/** Đưa widget tới chỗ thả. Hàng trống vì vừa lấy widget cuối cùng đi thì bỏ luôn hàng đó. */
export function placeWidget(
    layout: DashboardLayout,
    id: WidgetId,
    to: Target,
): DashboardLayout {
    const from = layout.rows.findIndex((r) => r.cells.flat().includes(id));
    let target = to;

    // bỏ widget ra khỏi chỗ cũ trước; cùng ô mà đứng trước chỗ thả thì vị trí thả lùi một
    if (target.kind === 'cell') {
        const old = layout.rows[target.row].cells[target.cell].indexOf(id);

        if (old >= 0 && old < target.index) {
            target = { ...target, index: target.index - 1 };
        }
    }

    const rows = layout.rows.map((r) => ({
        ...r,
        cells: r.cells.map((c) => c.filter((w) => w !== id)),
    }));
    const hidden = layout.hidden.filter((w) => w !== id);

    if (target.kind === 'hidden') {
        hidden.push(id);
    } else if (target.kind === 'cell') {
        rows[target.row].cells[target.cell].splice(target.index, 0, id);
    } else if (target.kind === 'column') {
        const r = rows[target.row];
        r.columns = WIDER[r.cells.length];
        r.cells.splice(target.at, 0, [id]);
    }

    const emptied =
        from >= 0 && rows[from].cells.every((c) => c.length === 0)
            ? from
            : null;

    if (target.kind === 'row') {
        rows.splice(target.at, 0, row('one', [id]));
    }

    if (emptied !== null) {
        rows.splice(
            target.kind === 'row' && target.at <= emptied
                ? emptied + 1
                : emptied,
            1,
        );
    }

    return { ...layout, rows, hidden };
}

export const setColumns = (
    layout: DashboardLayout,
    index: number,
    columns: Columns,
): DashboardLayout => ({
    ...layout,
    rows: layout.rows.map((r, i) => (i === index ? fit(columns, r.cells) : r)),
});

export const addRow = (
    layout: DashboardLayout,
    columns: Columns,
): DashboardLayout => ({ ...layout, rows: [...layout.rows, fit(columns, [])] });

/** Bỏ một hàng: widget trong hàng chuyển sang phần đang ẩn */
export const removeRow = (
    layout: DashboardLayout,
    index: number,
): DashboardLayout => ({
    ...layout,
    rows: layout.rows.filter((_, i) => i !== index),
    hidden: [...layout.hidden, ...layout.rows[index].cells.flat()],
});

export function swapRows(
    layout: DashboardLayout,
    a: number,
    b: number,
): DashboardLayout {
    const rows = [...layout.rows];
    [rows[a], rows[b]] = [rows[b], rows[a]];

    return { ...layout, rows };
}

/** Chỗ kế tiếp khi bấm phím mũi tên trên nút sáu chấm; null = hết chỗ đi */
export function stepTarget(
    layout: DashboardLayout,
    id: WidgetId,
    key: 'ArrowUp' | 'ArrowDown' | 'ArrowLeft' | 'ArrowRight',
): Target | null {
    const r = layout.rows.findIndex((x) => x.cells.flat().includes(id));

    if (r < 0) {
        return key === 'ArrowUp' && layout.rows.length < MAX_ROWS
            ? { kind: 'row', at: layout.rows.length }
            : null;
    }

    const { cells } = layout.rows[r];
    const c = cells.findIndex((x) => x.includes(id));
    const i = cells[c].indexOf(id);

    if (key === 'ArrowLeft' || key === 'ArrowRight') {
        const cell = c + (key === 'ArrowLeft' ? -1 : 1);

        return cells[cell]
            ? {
                  kind: 'cell',
                  row: r,
                  cell,
                  index: Math.min(i, cells[cell].length),
              }
            : null;
    }

    const up = key === 'ArrowUp';

    if (up ? i > 0 : i < cells[c].length - 1) {
        return { kind: 'cell', row: r, cell: c, index: up ? i - 1 : i + 2 };
    }

    // hết ô: sang hàng kề bên, cột gần nhất
    const next = layout.rows[r + (up ? -1 : 1)];

    if (!next) {
        return null;
    }

    const cell = Math.min(c, next.cells.length - 1);

    return {
        kind: 'cell',
        row: r + (up ? -1 : 1),
        cell,
        index: up ? next.cells[cell].length : 0,
    };
}

/** Bỏ các hàng để trống, làm trước khi lưu */
export const trimRows = (layout: DashboardLayout): DashboardLayout => ({
    ...layout,
    rows: layout.rows.filter((r) => r.cells.some((c) => c.length > 0)),
});

/** Thứ tự khi màn hẹp gộp các cột của một hàng làm một: xen kẽ từ trái sang, từ trên xuống */
export const stackOrder = (cell: number, index: number, cells: number) =>
    index * cells + cell;

const shape = (l: DashboardLayout) =>
    JSON.stringify([
        l.rows.map((r) => [r.columns, r.cells]),
        [...l.hidden].sort(),
        l.stats,
        [...l.stats_hidden].sort(),
    ]);

export const sameLayout = (a: DashboardLayout, b: DashboardLayout): boolean =>
    shape(a) === shape(b);
