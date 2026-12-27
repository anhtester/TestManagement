import { describe, expect, it } from 'vite-plus/test';
import {
    cellToMarkdown,
    keepCell,
    keepDashes,
    markdownToCell,
} from '@/lib/markdown';

describe('ô bảng ↔ Markdown của trình soạn thảo', () => {
    it('danh sách và đoạn quay về đúng dạng <br> của repo skills', () => {
        const cell = 'Đăng nhập\n1. Mở trang\n2. Bấm **Gửi**\nKết thúc';
        expect(
            markdownToCell(cellToMarkdown(cell.replaceAll('\n', '<br>'))),
        ).toBe(cell);
    });

    it('ô không sửa gì giữ nguyên chữ gốc, kể cả dòng trống', () => {
        const cell = 'Thấy nút `Login`<br><br>🔧 Ghi chú';
        expect(keepCell(cellToMarkdown(cell), cell)).toBe(cell);
        expect(keepCell(cellToMarkdown(cell) + ' thêm', cell)).toBe(
            'Thấy nút `Login`\n🔧 Ghi chú thêm',
        );
    });

    it('bước ghi "-" là chữ, không thành danh sách con rỗng', () => {
        expect(keepDashes(cellToMarkdown('1. -<br>2. Báo lỗi'))).toBe(
            '1. \\-\n2. Báo lỗi',
        );
        expect(keepDashes('1. - có chữ\n- a\n-')).toBe('1. - có chữ\n- a\n-');
    });

    it('bỏ dấu ngắt dòng cứng của trình soạn thảo', () => {
        expect(markdownToCell('a  \nb\\\nc\n\n\n- d\n- e\n')).toBe(
            'a\nb\nc\n- d\n- e',
        );
    });
});
