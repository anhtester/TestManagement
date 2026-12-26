import { describe, expect, it } from 'vite-plus/test';
import { createDuplicateGuard, requestKey } from '@/lib/duplicate-guard';

describe('chặn gửi hai lần', () => {
    it('đang gửi thì bản y hệt bị bỏ, bản khác vẫn đi', () => {
        const guard = createDuplicateGuard(() => 0);
        const save = requestKey({ method: 'post', url: '/a', data: { x: 1 } });
        const other = requestKey({ method: 'post', url: '/a', data: { x: 2 } });

        expect(guard.start(save)).toBe(true);
        expect(guard.start(save)).toBe(false);
        expect(guard.start(other)).toBe(true);
    });

    it('server trả lời nhanh hơn cú bấm thứ hai vẫn chặn, bấm lại sau đó thì đi', () => {
        let time = 0;
        const k = { target: 'post /a', body: '' };
        const guard = createDuplicateGuard(() => time);
        guard.start(k);
        time = 50;
        guard.finish(k);
        time = 200;
        expect(guard.start(k)).toBe(false);
        time = 700;
        expect(guard.start(k)).toBe(true);
    });

    it('đổi qua lại nhanh thì lần cuối vẫn được gửi', () => {
        const guard = createDuplicateGuard(() => 0);
        const theme = (data: string) =>
            requestKey({ method: 'patch', url: '/preferences', data });

        expect(guard.start(theme('dark'))).toBe(true);
        expect(guard.start(theme('light'))).toBe(true);
        expect(guard.start(theme('dark'))).toBe(true);
    });

    it('sửa ô rồi gửi lại ngay thì đi, đang gửi dở thì vẫn chặn', () => {
        const guard = createDuplicateGuard(() => 0);
        const k = { target: 'post /a', body: 'x' };
        guard.start(k);
        guard.edited();
        expect(guard.start(k)).toBe(false);
        guard.finish(k);
        guard.edited();
        expect(guard.start(k)).toBe(true);
    });

    it('file khác nhau là nội dung khác nhau', () => {
        const key = (name: string) => {
            const data = new FormData();
            data.append('file', new File(['x'], name, { lastModified: 1 }));

            return requestKey({ method: 'post', url: '/f', data });
        };

        expect(key('a.png')).toEqual(key('a.png'));
        expect(key('a.png')).not.toEqual(key('b.png'));
    });
});
