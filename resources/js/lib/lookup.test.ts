import { describe, expect, it } from 'vite-plus/test';
import { answerOf } from '@/lib/lookup';

describe('kết quả tìm của đúng chữ đang gõ', () => {
    it('danh sách của câu cũ thì chưa chọn được gì', () => {
        const first = { q: '', rows: ['CRM-40'] };

        expect(answerOf(null, '')).toBeNull();
        expect(answerOf(first, '')).toEqual(['CRM-40']);
        expect(answerOf(first, 'CRM-29')).toBeNull();
        expect(answerOf({ q: 'CRM-2', rows: ['CRM-2'] }, 'CRM-29')).toBeNull();
    });

    it('khoảng trắng hai đầu không tính; không thấy gì vẫn là câu trả lời', () => {
        expect(answerOf({ q: 'CRM-29', rows: ['CRM-29'] }, ' CRM-29 ')).toEqual(
            ['CRM-29'],
        );
        expect(answerOf({ q: 'x', rows: [] }, 'x')).toEqual([]);
    });
});
