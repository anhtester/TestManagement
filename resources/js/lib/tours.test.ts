import { describe, expect, it } from 'vite-plus/test';
import { PAGES, tourFor } from '@/lib/tours';
import en from '../../../lang/en.json';
import vi from '../../../lang/vi.json';

describe('tour của trang', () => {
    it.each(['dashboard', 'projects/show', ...PAGES])(
        '%s đủ chữ ở cả hai ngôn ngữ',
        (page) => {
            const keys = tourFor(page, true)!.steps.flatMap((s) => [
                s.title,
                s.text,
            ]);

            expect(keys.filter((k) => !(k in vi) || !(k in en))).toEqual([]);
        },
    );
});
