import { describe, expect, it } from 'vite-plus/test';
import { hasData, isMacJunk } from '@/lib/import-files';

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
