import { describe, expect, it } from 'vite-plus/test';
import { SETUP_GUIDES } from '@/lib/setup-guides';
import en from '../../../lang/en.json';
import vi from '../../../lang/vi.json';

const NEEDS = Object.keys(vi).filter((k) => k.startsWith('setup_guide.need.'));

describe('hướng dẫn lấy khoá của dịch vụ ngoài', () => {
    it.each(Object.entries(SETUP_GUIDES))(
        '%s đủ và đúng số bước ở cả hai ngôn ngữ',
        (name, guide) => {
            const prefix = `setup_guide.${name}.`;
            const steps = Array.from(
                { length: guide.steps },
                (_, i) => prefix + (i + 1),
            );

            for (const words of [vi, en]) {
                expect(
                    Object.keys(words).filter((k) => k.startsWith(prefix)),
                ).toEqual(steps);
                expect(words).toHaveProperty([guide.link]);
            }

            expect(guide.href).toMatch(/^https:\/\//);
        },
    );

    it('quyền cần cấp cho token có đủ hai ngôn ngữ', () => {
        expect(NEEDS.length).toBeGreaterThan(0);
        expect(NEEDS.filter((k) => !(k in en))).toEqual([]);
    });
});
