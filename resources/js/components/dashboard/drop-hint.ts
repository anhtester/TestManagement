import { canAddColumn, MAX_ROWS } from '@/lib/dashboard-layout';
import type { DashboardLayout, Target, WidgetId } from '@/lib/dashboard-layout';

/** Khung gợi ý, toạ độ tính trong khung của màn sắp xếp */
export type Hint = {
    target: Target;
    box: { top: number; left: number; width: number; height: number };
};

/** Con trỏ sát mép trên, dưới của hàng: chèn hàng mới. Sát mép trái, phải của ô: thêm cột */
const ROW_EDGE = 14;
const COLUMN_EDGE = 26;
/** Độ dày của khung gợi ý khi chèn vào giữa hai thứ */
const THICK = 40;
const COLUMN_WIDTH = 88;

const rects = (root: Element, selector: string) =>
    [...root.querySelectorAll(selector)].map((el) =>
        el.getBoundingClientRect(),
    );

/** Khoảng cách từ một điểm tới một đoạn thẳng; 0 = nằm trong */
const away = (at: number, from: number, to: number) =>
    Math.max(from - at, at - to, 0);

const nearest = (distances: number[]) =>
    distances.indexOf(Math.min(...distances));

/**
 * Con trỏ đang ở đâu thì widget sẽ rơi vào đâu. Đọc thẳng vị trí đang hiện trên màn hình mỗi lần hỏi, và bố cục đứng yên
 * suốt lúc kéo, nên trang cuộn hay đổi cỡ thì gợi ý vẫn đúng. null = thả ở đây không đổi gì.
 */
export function findHint(
    root: Element,
    layout: DashboardLayout,
    id: WidgetId,
    x: number,
    y: number,
): Hint | null {
    const frame = root.getBoundingClientRect();
    const at = (
        target: Target,
        top: number,
        left: number,
        width: number,
        height: number,
    ): Hint => ({
        target,
        box: { top: top - frame.top, left: left - frame.left, width, height },
    });
    const [hidden] = rects(root, '[data-hidden-zone]');
    const lines = rects(root, '[data-row]');

    if (away(x, frame.left, frame.right) > COLUMN_EDGE) {
        return null;
    }

    if (hidden && y >= hidden.top) {
        return layout.hidden.includes(id) || y > hidden.bottom
            ? null
            : at(
                  { kind: 'hidden' },
                  hidden.top,
                  hidden.left,
                  hidden.width,
                  hidden.height,
              );
    }

    const alone = layout.rows.findIndex(
        (r) => r.cells.flat().length === 1 && r.cells.flat()[0] === id,
    );
    const newRow = (index: number): Hint | null => {
        // hàng chỉ có đúng widget này: đặt ngay trên hay dưới chính nó thì vẫn ở chỗ cũ
        const still =
            alone >= 0 &&
            layout.rows[alone].columns === 'one' &&
            (index === alone || index === alone + 1);

        if (still || (layout.rows.length >= MAX_ROWS && alone < 0)) {
            return null;
        }

        const above = lines[index - 1]?.bottom;
        const below = lines[index]?.top;
        const middle =
            above === undefined
                ? (below ?? frame.top + THICK / 2)
                : below === undefined
                  ? above
                  : (above + below) / 2;

        return at(
            { kind: 'row', at: index },
            Math.max(frame.top, middle - THICK / 2),
            frame.left,
            frame.width,
            THICK,
        );
    };

    const row = lines.findIndex((l) => y <= l.bottom - ROW_EDGE);

    if (row < 0) {
        return newRow(lines.length);
    }

    if (y < lines[row].top + ROW_EDGE) {
        return newRow(row);
    }

    const line = root.querySelectorAll('[data-row]')[row];
    const cells = rects(line, '[data-cell]');
    const stacked = cells.length > 1 && cells[1].top >= cells[0].bottom - 2;
    const cell = stacked
        ? nearest(cells.map((c) => away(y, c.top, c.bottom)))
        : nearest(cells.map((c) => away(x, c.left, c.right)));
    const box = cells[cell];

    // màn hẹp các cột đang chồng lên nhau: không có mép trái, phải để thêm cột
    if (
        !stacked &&
        frame.width >= 640 &&
        canAddColumn(layout.rows[row]) &&
        !(alone === row && cells.length === 1)
    ) {
        const side =
            x < box.left + COLUMN_EDGE
                ? cell
                : x > box.right - COLUMN_EDGE
                  ? cell + 1
                  : null;

        if (side !== null) {
            const before = cells[side - 1]?.right;
            const after = cells[side]?.left;
            const middle =
                before === undefined
                    ? after + COLUMN_WIDTH / 2
                    : after === undefined
                      ? before - COLUMN_WIDTH / 2
                      : (before + after) / 2;

            return at(
                { kind: 'column', row, at: side },
                box.top,
                middle - COLUMN_WIDTH / 2,
                COLUMN_WIDTH,
                Math.max(...cells.map((c) => c.height)),
            );
        }
    }

    const tiles = rects(
        line.querySelectorAll('[data-cell]')[cell],
        '[data-widget]',
    );

    if (tiles.length === 0) {
        return at(
            { kind: 'cell', row, cell, index: 0 },
            box.top,
            box.left,
            box.width,
            box.height,
        );
    }

    const index = tiles.filter((t) => y > t.top + t.height / 2).length;
    // danh sách trên màn hình có thể thiếu widget vai trò không xem được: đổi về vị trí trong bố cục
    const shown = [
        ...line
            .querySelectorAll('[data-cell]')
            [cell].querySelectorAll('[data-widget]'),
    ].map((el) => el.getAttribute('data-widget') as WidgetId);
    const list = layout.rows[row].cells[cell];
    const real =
        index < shown.length ? list.indexOf(shown[index]) : list.length;
    const old = shown.indexOf(id);

    if (old >= 0 && (index === old || index === old + 1)) {
        return null;
    }

    const above = tiles[index - 1]?.bottom;
    const below = tiles[index]?.top;
    const middle =
        above === undefined
            ? below - 4
            : below === undefined
              ? above + 4
              : (above + below) / 2;

    return at(
        { kind: 'cell', row, cell, index: real },
        middle - THICK / 2,
        box.left,
        box.width,
        THICK,
    );
}
