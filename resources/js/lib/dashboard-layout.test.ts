import { describe, expect, it } from 'vite-plus/test';
import {
    addRow,
    COLUMNS,
    DEFAULT_LAYOUT,
    placeWidget,
    readLayout,
    removeRow,
    sameLayout,
    setColumns,
    stepTarget,
    trimRows,
    WIDGETS,
} from '@/lib/dashboard-layout';
import type { DashboardLayout } from '@/lib/dashboard-layout';

/** Hai hàng, còn lại đang ẩn: đủ nhỏ để đọc được từng bước */
const BASE = readLayout({
    rows: [
        { columns: 'one', cells: [['stats']] },
        {
            columns: 'half',
            cells: [
                ['my-work', 'by-project', 'recent-runs'],
                ['attention', 'bug-months', 'bug-severity', 'milestones'],
            ],
        },
    ],
});

const cells = (l: DashboardLayout) => l.rows.map((r) => r.cells);
/** Mỗi widget có đúng một chỗ, mỗi hàng đủ số ô theo kiểu chia cột */
const valid = (l: DashboardLayout) => {
    expect(
        [...l.rows.flatMap((r) => r.cells.flat()), ...l.hidden].sort(),
    ).toEqual([...WIDGETS].sort());
    l.rows.forEach((r) =>
        expect(r.cells).toHaveLength(COLUMNS[r.columns].length),
    );
};

describe('readLayout', () => {
    it('falls back to the default layout', () => {
        expect(readLayout(null)).toEqual(DEFAULT_LAYOUT);
        expect(readLayout('x')).toEqual(DEFAULT_LAYOUT);
        expect(sameLayout(readLayout({}), DEFAULT_LAYOUT)).toBe(true);
        valid(DEFAULT_LAYOUT);
    });

    it('drops unknown and repeated ids and keeps new widgets hidden', () => {
        const layout = readLayout({
            rows: [
                { columns: 'four', cells: [['stats', 'gone'], ['stats']] },
                { columns: 'five', cells: [['attention']] },
                { columns: 'one', cells: [['my-work'], ['calendar']] },
                { columns: 'half', cells: [[], []] },
            ],
            hidden: ['modules'],
            stats: ['open_bugs', 'gone', 'projects'],
            stats_hidden: ['runs', 'gone'],
        });

        expect(cells(layout)).toEqual([
            [['stats'], [], [], []],
            [['my-work', 'calendar']],
        ]);
        expect(layout.hidden[0]).toBe('modules');
        expect(layout.hidden).toContain('attention');
        expect(layout.stats.slice(0, 2)).toEqual(['open_bugs', 'projects']);
        expect(layout.stats_hidden).toEqual(['runs']);
        valid(layout);
    });

    it('turns the first saved format into rows', () => {
        const layout = readLayout({
            top: ['stats', 'bug-months'],
            left: ['my-work'],
            right: ['attention'],
            hidden: ['by-project'],
        });

        expect(cells(layout)).toEqual([
            [['stats', 'bug-months']],
            [['my-work'], ['attention']],
        ]);
        valid(layout);
    });
});

describe('placeWidget', () => {
    it('moves inside a cell, counting from the list the user sees', () => {
        const down = placeWidget(BASE, 'my-work', {
            kind: 'cell',
            row: 1,
            cell: 0,
            index: 2,
        });

        expect(down.rows[1].cells[0]).toEqual([
            'by-project',
            'my-work',
            'recent-runs',
        ]);
        valid(down);
    });

    it('adds a column up to four', () => {
        let layout = placeWidget(BASE, 'calendar', {
            kind: 'column',
            row: 1,
            at: 1,
        });

        expect(layout.rows[1].columns).toBe('three');
        expect(layout.rows[1].cells[1]).toEqual(['calendar']);
        layout = placeWidget(layout, 'modules', {
            kind: 'column',
            row: 1,
            at: 3,
        });
        expect(layout.rows[1].columns).toBe('four');
        expect(layout.rows[1].cells[3]).toEqual(['modules']);
        valid(layout);
    });

    it('adds a row anywhere and drops the row it emptied', () => {
        const last = placeWidget(BASE, 'stats', {
            kind: 'row',
            at: 2,
        });

        expect(last.rows.map((r) => r.columns)).toEqual(['half', 'one']);
        expect(last.rows[1].cells).toEqual([['stats']]);
        const first = placeWidget(last, 'stats', { kind: 'row', at: 0 });

        expect(sameLayout(first, BASE)).toBe(true);
        expect(
            sameLayout(
                placeWidget(BASE, 'stats', { kind: 'row', at: 1 }),
                BASE,
            ),
        ).toBe(true);
        valid(last);
    });

    it('hides a widget', () => {
        const layout = placeWidget(BASE, 'stats', { kind: 'hidden' });

        expect(layout.rows).toHaveLength(1);
        expect(layout.hidden.at(-1)).toBe('stats');
        valid(layout);
    });
});

describe('rows', () => {
    it('keeps widgets when a row gets fewer columns or is removed', () => {
        const one = setColumns(BASE, 1, 'one');

        expect(one.rows[1].cells[0]).toHaveLength(7);
        valid(one);
        valid(removeRow(one, 1));
        const empty = addRow(one, 'four');

        expect(empty.rows[2].cells).toHaveLength(4);
        expect(trimRows(empty).rows).toHaveLength(2);
    });

    it('walks through every place with the arrow keys', () => {
        let layout = BASE;
        const press = (key: Parameters<typeof stepTarget>[2]) => {
            const to = stepTarget(layout, 'my-work', key);
            layout = to ? placeWidget(layout, 'my-work', to) : layout;
            valid(layout);
        };

        press('ArrowUp');
        expect(layout.rows[0].cells[0]).toEqual(['stats', 'my-work']);
        press('ArrowDown');
        expect(layout.rows[1].cells[0][0]).toBe('my-work');
        press('ArrowDown');
        expect(layout.rows[1].cells[0][1]).toBe('my-work');
        press('ArrowRight');
        expect(layout.rows[1].cells[1][1]).toBe('my-work');
        press('ArrowRight');
        expect(layout.rows[1].cells[1][1]).toBe('my-work');
    });
});
