import { describe, expect, it } from 'vite-plus/test';
import { itemPath, splitItems } from '@/lib/item-links';

const at = { project: 'CRM', requirements: true, testCases: true };
const links = (text: string, to = at) =>
    splitItems(text, to)
        .filter((p) => p.href)
        .map((p) => p.text);

describe('mã trong nội dung thành link', () => {
    it('mỗi loại mã tới đúng trang', () => {
        expect(itemPath('REQ-LOGIN-01', at)).toBe(
            '/projects/CRM/requirements?open=REQ-LOGIN-01',
        );
        expect(itemPath('AMB-CUST-14', at)).toBe(
            '/projects/CRM/requirements/ambiguities?open=AMB-CUST-14',
        );
        expect(itemPath('RISK-CUST-02', at)).toBe(
            '/projects/CRM/requirements/risks?open=RISK-CUST-02',
        );
        expect(itemPath('CRM_LOGIN_TC_001', at)).toBe(
            '/projects/CRM/test-cases?open=CRM_LOGIN_TC_001',
        );
        expect(itemPath('CRM-12', at)).toBe('/projects/CRM/ticket/CRM-12');
        expect(itemPath('CRM-R6', at)).toBe('/projects/CRM/run/CRM-R6');
        expect(itemPath('CRM-A3', at)).toBe('/projects/CRM/automation/CRM-A3');
        expect(itemPath('CRM-J1', at)).toBe('/projects/CRM/job/CRM-J1');
    });

    it('giữ nguyên chữ quanh mã', () => {
        const text = 'Sửa REQ-LOGIN-44, xem CRM_LOGIN_TC_001 (bug CRM-7).';

        expect(links(text)).toEqual([
            'REQ-LOGIN-44',
            'CRM_LOGIN_TC_001',
            'CRM-7',
        ]);
        expect(
            splitItems(text, at)
                .map((p) => p.text)
                .join(''),
        ).toBe(text);
    });

    it('không đụng tên file, đường dẫn, mã của dự án khác', () => {
        expect(
            links(
                'docs/REQ-LOGIN-01.md, https://x.vn/CRM-12, BK_AUTH_TC_001, UTF-8, CRM-12-a',
            ),
        ).toEqual([]);
    });

    it('không có quyền xem thì để chữ thường', () => {
        expect(
            links('REQ-LOGIN-01 · CRM_LOGIN_TC_001 · CRM-7', {
                ...at,
                requirements: false,
                testCases: false,
            }),
        ).toEqual(['CRM-7']);
    });
});
