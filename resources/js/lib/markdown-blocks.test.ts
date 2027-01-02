import { TaskItem, TaskList } from '@tiptap/extension-list';
import { TableKit } from '@tiptap/extension-table';
import { MarkdownManager } from '@tiptap/markdown';
import StarterKit from '@tiptap/starter-kit';
import { describe, expect, it } from 'vite-plus/test';
import { fromEditor, toEditor } from '@/lib/editor-markdown';
import {
    CELL_BREAK,
    cellToMarkdown,
    keepSigns,
    markCellBreaks,
    markdownToCell,
} from '@/lib/markdown';
import { rehypeCellBreaks } from '@/lib/markdown-table';

// cùng bộ phần mở rộng với components/editor/rich-editor.tsx
const manager = new MarkdownManager({
    extensions: [
        StarterKit.configure({
            underline: false,
            heading: { levels: [1, 2, 3, 4, 5, 6] },
        }),
        TableKit,
        TaskList,
        TaskItem.configure({ nested: true }),
    ],
});
/** Mở ra sửa rồi lưu, như ô mô tả của ticket */
const reopen = (md: string) =>
    fromEditor(manager.serialize(manager.parse(toEditor(cellToMarkdown(md)))));
/** Như ô của test case, requirement (basic) */
const reopenCell = (md: string) =>
    markdownToCell(
        fromEditor(
            manager.serialize(
                manager.parse(toEditor(keepSigns(cellToMarkdown(md)))),
            ),
        ),
    );

const YAML = '```yaml\njobs:\n- a: 1\n- b: 2\n\n1. c\nend: x\n```';

describe('bài viết Markdown: hiện ra và mở lại để sửa', () => {
    it('khối mã giữ nguyên từng dòng', () => {
        expect(cellToMarkdown(YAML)).toBe(YAML);
        expect(reopen(YAML)).toBe(YAML);
        expect(reopen(reopen(`Chạy:\n\n${YAML}\n\nXong`))).toBe(
            `Chạy:\n\n${YAML}\n\nXong`,
        );
        expect(cellToMarkdown('~~~\n- a\nb\n~~~\n- c\nd')).toBe(
            '~~~\n- a\nb\n~~~\n- c\n\nd',
        );
    });

    it('<br> trong ô của bảng không làm vỡ bảng', () => {
        const table = '| A | B |\n| --- | --- |\n| 1<br>2 | x |';
        expect(cellToMarkdown(table)).toBe(table);
        const rows = manager.parse(toEditor(cellToMarkdown(table))).content;
        expect(rows?.[0].content).toHaveLength(2);
        expect(markCellBreaks(table)).toContain(`1${CELL_BREAK}2`);
        expect(reopen(table)).toContain('1<br>2');
    });

    it('chữ có dấu | mà không phải bảng vẫn xuống dòng ở <br>', () => {
        expect(cellToMarkdown('| a<br>b')).toBe('| a  \nb');
    });

    it('dấu đánh dấu thành thẻ br', () => {
        const tree = {
            type: 'root',
            children: [{ type: 'text', value: `1${CELL_BREAK}2` }],
        };
        rehypeCellBreaks()(tree);
        expect(tree.children.map((c) => c.type)).toEqual([
            'text',
            'element',
            'text',
        ]);
    });

    it('Shift+Enter trong một bước không đẩy dòng dưới ra khỏi danh sách', () => {
        expect(cellToMarkdown('1. a  \na2\n2. b')).toBe('1. a  \na2\n2. b');
    });

    it('tiêu đề cấp 4 trở xuống còn nguyên', () => {
        expect(reopen('#### Bước\n\nchữ')).toBe('#### Bước\n\nchữ');
    });
});

describe('ô của test case, requirement', () => {
    it('dấu > và [x]: đầu dòng là chữ thường', () => {
        for (const cell of [
            '>= 8 ký tự',
            'Nhập:\n> 5 giây',
            '[URL]: https://a.example/x',
        ]) {
            expect(reopenCell(cell)).toBe(cell);
        }

        expect(
            JSON.stringify(
                manager.parse(toEditor(keepSigns(cellToMarkdown('>= 8')))),
            ),
        ).toContain('>= 8');
    });
});
