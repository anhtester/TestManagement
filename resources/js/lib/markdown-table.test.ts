import { describe, expect, it } from 'vite-plus/test';
import { rehypeFitColumns } from '@/lib/markdown-table';
import type { Node } from '@/lib/markdown-table';

const el = (tagName: string, ...children: Node[]): Node => ({
    type: 'element',
    tagName,
    properties: {},
    children,
});
const table = (...rows: string[][]) =>
    el(
        'table',
        ...rows.map((row) =>
            el('tr', ...row.map((value) => el('td', { type: 'text', value }))),
        ),
    );
const classes = (tree: Node) => {
    rehypeFitColumns()(tree);

    return [
        ...JSON.stringify(tree).matchAll(/"className":\["([\w-]+)"\]/g),
    ].map((m) => m[1]);
};

describe('chia cột bảng Markdown', () => {
    it('cột ngắn ôm sát chữ, tính theo ô dài nhất của cột', () => {
        const long = 'Bạn gõ lệnh ở dự án, có nhiều repo thì chọn repo';
        expect(classes(el('div', table(['1', 'Ngắn'], ['2', long])))).toEqual([
            'col-short',
            'col-long',
            'col-short',
            'col-long',
        ]);
    });

    it('bảng toàn cột ngắn thì để nguyên', () => {
        expect(classes(el('div', table(['1', 'Đạt'])))).toEqual([]);
    });
});
