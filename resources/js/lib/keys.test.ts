import { describe, expect, it } from 'vitest';
import { commandKey, keyText } from '@/lib/keys';

describe('keyText', () => {
    it('đổi tên phím sang kiểu Mac', () => {
        expect(keyText('Đậm (Ctrl+B)', true)).toBe('Đậm (⌘B)');
        expect(keyText('Ctrl+Y', true)).toBe('⇧⌘Z');
        expect(keyText('Gõ @ để nhắc tên, Ctrl+Enter để gửi', true)).toBe(
            'Gõ @ để nhắc tên, ⌘ Enter để gửi',
        );
        expect(keyText('`Ctrl + Enter` để gửi', true)).toBe('`⌘ Enter` để gửi');
        expect(keyText('Bấm `Ctrl K` ở bất kỳ đâu', true)).toBe(
            'Bấm `⌘K` ở bất kỳ đâu',
        );
    });

    it('giữ nguyên ở Windows, Linux', () => {
        expect(keyText('Ctrl+B', false)).toBe('Ctrl+B');
    });
});

describe('commandKey', () => {
    const ctrl = { ctrlKey: true, metaKey: false };
    const meta = { ctrlKey: false, metaKey: true };

    it('Mac nhận ⌘, không chiếm Ctrl của hệ điều hành', () => {
        expect([commandKey(meta, true), commandKey(ctrl, true)]).toEqual([
            true,
            false,
        ]);
    });

    it('máy khác nhận Ctrl', () => {
        expect([commandKey(meta, false), commandKey(ctrl, false)]).toEqual([
            false,
            true,
        ]);
    });
});
