import { describe, expect, it } from 'vite-plus/test';
import { changedFields, editMarks, pickFields } from '@/lib/changed-fields';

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

describe('form sửa gửi kèm dấu vết lúc mở', () => {
    const opened = { name: 'Smoke', test_cases: [1, 2] };

    it('báo đúng ô đã sửa và trả lại dấu vết', () => {
        expect(
            editMarks(opened, { ...opened, test_cases: [1] }, { name: 'a' }),
        ).toEqual({ seen: { name: 'a' }, changed: ['test_cases'] });
    });

    it('tạo mới thì không gửi gì thêm', () => {
        expect(editMarks(opened, { ...opened, name: 'X' }, null)).toEqual({});
    });
});
