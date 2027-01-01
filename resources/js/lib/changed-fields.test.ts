import { describe, expect, it } from 'vite-plus/test';
import { changedFields, pickFields } from '@/lib/changed-fields';

describe('chỉ gửi ô đã sửa', () => {
    const opened = { title: 'A', steps: '1. Mở', tags: ['@Smoke'] };

    it('ô không đụng tới thì không gửi, ô xoá trống vẫn gửi', () => {
        const names = changedFields(opened, { ...opened, steps: '', tags: [] });

        expect(names).toEqual(['steps', 'tags']);
        expect(
            pickFields({ title: 'A', steps: null, tags: [] }, names),
        ).toEqual({ steps: null, tags: [] });
    });

    it('sửa rồi trả lại như cũ thì coi như chưa sửa', () => {
        expect(changedFields(opened, { ...opened, tags: ['@Smoke'] })).toEqual(
            [],
        );
    });
});
