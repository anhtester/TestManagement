import { describe, expect, it } from 'vite-plus/test';
import {
    DEFAULT_LAYOUT,
    LISTS,
    listOf,
    moveWidget,
    readLayout,
    sameLayout,
    STATS,
} from '@/lib/dashboard-layout';

const every = LISTS.flatMap((l) => DEFAULT_LAYOUT[l]).sort();
const widgets = (layout: typeof DEFAULT_LAYOUT) =>
    LISTS.flatMap((l) => layout[l]).sort();

describe('readLayout', () => {
    it('falls back to the default layout', () => {
        expect(readLayout(null)).toEqual(DEFAULT_LAYOUT);
        expect(readLayout('x')).toEqual(DEFAULT_LAYOUT);
        expect(sameLayout(readLayout({}), DEFAULT_LAYOUT)).toBe(true);
    });

    it('drops unknown and repeated ids, and puts new widgets in their default place', () => {
        const layout = readLayout({
            top: ['milestones', 'gone', 'milestones'],
            left: ['milestones', 'attention'],
            hidden: ['stats'],
            stats: ['open_bugs', 'gone', 'projects'],
            stats_hidden: ['runs', 'gone'],
        });

        expect(layout.top).toEqual(['milestones']);
        expect(layout.left).toEqual([
            'attention',
            'my-work',
            'by-project',
            'recent-runs',
        ]);
        expect(layout.right).toEqual(['bug-months', 'bug-severity']);
        expect(layout.hidden).toEqual([
            'stats',
            'results',
            'coverage',
            'automation',
        ]);
        expect(widgets(layout)).toEqual(every);
        expect(layout.stats.slice(0, 2)).toEqual(['open_bugs', 'projects']);
        expect(layout.stats).toHaveLength(STATS.length);
        expect(layout.stats_hidden).toEqual(['runs']);
    });
});

describe('moveWidget', () => {
    it('keeps every widget exactly once', () => {
        const hidden = moveWidget(DEFAULT_LAYOUT, 'my-work', 'hidden');
        const back = moveWidget(hidden, 'my-work', 'top', 0);

        expect(listOf(hidden, 'my-work')).toBe('hidden');
        expect(back.top).toEqual(['my-work', 'stats']);
        expect(widgets(back)).toEqual(every);
        expect(sameLayout(back, DEFAULT_LAYOUT)).toBe(false);
    });
});
