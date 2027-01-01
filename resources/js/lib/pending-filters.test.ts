import { describe, expect, it } from 'vite-plus/test';
import { createPendingFilters } from '@/lib/pending-filters';

const shown = { q: '', platform: '', priority: '' };

describe('đổi nhiều ô lọc liền nhau', () => {
    it('đổi ô thứ hai khi server chưa trả lời ô thứ nhất: giữ cả hai', () => {
        const pending = createPendingFilters<typeof shown>();
        const first = pending.next(shown, { platform: 'web' });
        const second = pending.next(shown, { priority: 'high' });
        // lượt đầu bị lượt sau cắt ngang
        pending.done(first);

        expect(second).toEqual({ q: '', platform: 'web', priority: 'high' });
        expect(pending.next(shown, { q: 'a' })).toEqual({
            q: 'a',
            platform: 'web',
            priority: 'high',
        });
    });

    it('xong rồi thì theo bộ lọc của trang, kể cả khi vừa bấm Back', () => {
        const pending = createPendingFilters<typeof shown>();
        pending.done(pending.next(shown, { platform: 'web' }));

        expect(pending.next(shown, { priority: 'low' })).toEqual({
            q: '',
            platform: '',
            priority: 'low',
        });
    });

    it('bỏ lọc ghi đè phần đang chờ', () => {
        const pending = createPendingFilters<typeof shown>();
        pending.next(shown, { platform: 'web' });

        expect(pending.next(shown, { ...shown })).toEqual(shown);
    });
});
