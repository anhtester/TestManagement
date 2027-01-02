import { CELL_BREAK } from '@/lib/markdown';

/** Số chữ của ô dài nhất để coi là cột ngắn; cùng ngưỡng với App\Support\Guide */
const SHORT = 24;

export type Node = {
    type: string;
    tagName?: string;
    value?: string;
    properties?: Record<string, unknown>;
    children?: Node[];
};

const textOf = (node: Node): string =>
    node.value ?? (node.children ?? []).map(textOf).join('');

/** Ký tự đánh dấu xuống dòng trong ô (lib/markdown.ts, markCellBreaks) → <br> thật. Chạy sau rehype-sanitize. */
export function rehypeCellBreaks() {
    const split = (node: Node): void => {
        node.children = node.children?.flatMap((child) => {
            split(child);

            return child.type === 'text' && child.value?.includes(CELL_BREAK)
                ? child.value.split(CELL_BREAK).flatMap((value, i): Node[] => [
                      ...(i === 0
                          ? []
                          : [
                                {
                                    type: 'element',
                                    tagName: 'br',
                                    properties: {},
                                    children: [],
                                },
                            ]),
                      { type: 'text', value },
                  ])
                : [child];
        });
    };

    return split;
}

const find = (node: Node, ...tags: string[]): Node[] =>
    (node.children ?? []).flatMap((child) =>
        tags.includes(child.tagName ?? '') ? [child] : find(child, ...tags),
    );

/**
 * Bảng Markdown: cột toàn chữ ngắn (số thứ tự, mã, trạng thái) ôm sát chữ, chỗ còn lại dành cho cột chữ dài.
 * `Mã` ngắn (TC ID, tên trường) ở cột nào cũng gắn is-id để không bị cắt giữa chừng.
 * Chạy sau rehype-sanitize, vì bước đó bỏ hết class.
 */
export function rehypeFitColumns() {
    return (tree: Node) => {
        for (const table of find(tree, 'table')) {
            const rows = find(table, 'tr').map((tr) => find(tr, 'th', 'td'));
            const longest: number[] = [];

            for (const code of find(table, 'code')) {
                if (textOf(code).trim().length <= SHORT) {
                    code.properties = {
                        ...code.properties,
                        className: ['is-id'],
                    };
                }
            }

            for (const cells of rows) {
                cells.forEach((cell, i) => {
                    longest[i] = Math.max(
                        longest[i] ?? 0,
                        textOf(cell).trim().length,
                    );
                });
            }

            // cột nào cũng ngắn thì để trình duyệt tự chia
            if (longest.every((length) => length <= SHORT)) {
                continue;
            }

            for (const cells of rows) {
                cells.forEach((cell, i) => {
                    cell.properties = {
                        ...cell.properties,
                        className: [
                            longest[i] <= SHORT ? 'col-short' : 'col-long',
                        ],
                    };
                });
            }
        }
    };
}
