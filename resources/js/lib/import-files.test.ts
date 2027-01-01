import { describe, expect, it } from 'vite-plus/test';
import { hasData, importBody, isMacJunk, NO_CHOICES } from '@/lib/import-files';

describe('isMacJunk', () => {
    it('bỏ file phụ của macOS trong zip và ổ USB', () => {
        expect(isMacJunk('__MACOSX/docs/._a.md')).toBe(true);
        expect(isMacJunk('repo/__MACOSX/docs/a.md')).toBe(true);
        expect(isMacJunk('docs/requirements/login/web/._a.md')).toBe(true);
        expect(isMacJunk('._a.md')).toBe(true);
    });

    it('giữ file thật', () => {
        expect(isMacJunk('docs/requirements/_discovery/a.md')).toBe(false);
        expect(isMacJunk('docs/._thu-muc/a.md')).toBe(false);
        expect(isMacJunk('docs/a._b.md')).toBe(false);
    });
});

describe('hasData', () => {
    const file = (path: string, content: string) => ({ path, content });

    it('chỉ lấy file có bảng, kể cả tên cột viết khác', () => {
        expect(hasData(file('repo/CLAUDE.md', '# Hướng dẫn'))).toBe(false);
        for (const column of [
            'TC ID',
            'Test Case ID',
            'TC_ID',
            'tc-id',
            'Mã TC',
            'Requirement ID',
        ]) {
            expect(hasData(file('repo/a.md', `| ${column} | Tên |`))).toBe(
                true,
            );
        }
    });
});

describe('ô xác nhận của phần xem trước', () => {
    const files = [{ path: 'b.md', content: '| REQ ID |' }];

    it('file vừa chọn thì chưa tích ô nào: không mang "lấy bản trong file" của file trước sang', () => {
        expect(importBody(files, NO_CHOICES, true)).toEqual({
            files,
            accept_suspects: false,
            overwrite_web: false,
            stay: true,
        });
    });

    it('xem trước và ghi gửi đúng những ô đang tích', () => {
        const chosen = { ...NO_CHOICES, overwrite: true };
        expect(importBody(files, chosen, false)).toMatchObject({
            accept_suspects: false,
            overwrite_web: true,
        });
    });
});
