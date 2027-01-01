import { describe, expect, it } from 'vite-plus/test';
import { resultUnsaved } from '@/lib/result-draft';
import type { ResultDraft } from '@/lib/result-draft';

const blank: ResultDraft = { failed_step: '', actual: '', note: '', steps: {} };

describe('còn kết quả chưa lưu', () => {
    it('chưa gõ gì thì không hỏi, kể cả thừa khoảng trắng server đã cắt', () => {
        expect(resultUnsaved(blank, { ...blank })).toBe(false);
        expect(
            resultUnsaved(
                { ...blank, note: 'chậm' },
                { ...blank, note: 'chậm \n' },
            ),
        ).toBe(false);
    });

    it('gõ lý do, xoá chữ đã lưu, tích hay bỏ tích bước đều là chưa lưu', () => {
        expect(resultUnsaved(blank, { ...blank, actual: 'Trang trắng' })).toBe(
            true,
        );
        expect(resultUnsaved({ ...blank, note: 'cũ' }, blank)).toBe(true);
        expect(resultUnsaved(blank, { ...blank, steps: { 1: 'pass' } })).toBe(
            true,
        );
        expect(resultUnsaved({ ...blank, steps: { 1: 'pass' } }, blank)).toBe(
            true,
        );
    });

    it('bước tích theo thứ tự khác vẫn là như nhau', () => {
        expect(
            resultUnsaved(
                { ...blank, steps: { a: 'pass', b: 'fail' } },
                { ...blank, steps: { b: 'fail', a: 'pass' } },
            ),
        ).toBe(false);
    });
});
