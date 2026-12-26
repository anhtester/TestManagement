import { describe, expect, it } from 'vite-plus/test';
import { isMacJunk } from '@/lib/import-files';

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
