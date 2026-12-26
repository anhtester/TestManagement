import { describe, expect, it } from 'vite-plus/test';
import { pageNumbers, pageUrl } from '@/lib/page-numbers';

describe('số trang trên thanh phân trang', () => {
    it('ít trang thì hiện hết', () => {
        expect(pageNumbers(3, 4)).toEqual([1, 2, 3, 4]);
        expect(pageNumbers(1, 7)).toEqual([1, 2, 3, 4, 5, 6, 7]);
    });

    it('nhiều trang thì giữ đầu, cuối, quanh trang đang xem', () => {
        expect(pageNumbers(1, 12)).toEqual([1, 2, null, 12]);
        expect(pageNumbers(6, 12)).toEqual([1, null, 5, 6, 7, null, 12]);
        expect(pageNumbers(12, 12)).toEqual([1, null, 11, 12]);
    });

    it('chỉ bỏ qua một trang thì hiện luôn trang đó', () => {
        expect(pageNumbers(4, 12)).toEqual([1, 2, 3, 4, 5, null, 12]);
    });

    it('địa chỉ giữ bộ lọc, không đụng tham số khác', () => {
        expect(pageUrl('/x?per_page=50&page=3&q=a', 1)).toBe(
            '/x?per_page=50&page=1&q=a',
        );
    });
});
