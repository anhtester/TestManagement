import { describe, expect, it } from 'vite-plus/test';
import { fileName } from '@/lib/download';

describe('fileName', () => {
    it('reads quoted and unquoted names', () => {
        expect(fileName('attachment; filename=crm_20261225.zip')).toBe(
            'crm_20261225.zip',
        );
        expect(fileName('attachment; filename="bao cao.md"')).toBe(
            'bao cao.md',
        );
    });

    it('prefers the UTF-8 name', () => {
        expect(
            fileName(
                'attachment; filename="bao cao.md"; filename*=utf-8\'\'b%C3%A1o%20c%C3%A1o.md',
            ),
        ).toBe('báo cáo.md');
    });

    it('is null when the response is not a file', () => {
        expect(fileName(null)).toBeNull();
        expect(fileName('inline; filename="a.png"')).toBeNull();
    });
});
