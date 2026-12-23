import { describe, expect, it } from 'vite-plus/test';
import { markdownEdit } from './markdown-tools';
import type { MarkdownTool } from './markdown-tools';

/** Vùng chọn viết bằng ‹ › trong chữ; hai dấu liền nhau là con trỏ */
const press = (text: string, tool: MarkdownTool) => {
    const from = text.indexOf('‹');
    const to = text.indexOf('›') - 1;
    const value = text.replace(/[‹›]/g, '');
    const e = markdownEdit(value, from, to, tool);
    const next = value.slice(0, e.from) + e.text + value.slice(e.to);

    return `${next.slice(0, e.start)}‹${next.slice(e.start, e.end)}›${next.slice(e.end)}`;
};

describe('nút định dạng khi gõ thẳng Markdown', () => {
    it.each<[string, MarkdownTool, string]>([
        ['a ‹chữ› b', 'bold', 'a **‹chữ›** b'],
        ['a **‹chữ›** b', 'bold', 'a ‹chữ› b'],
        ['a ‹**chữ**› b', 'bold', 'a ‹chữ› b'],
        ['a‹ chữ › b', 'bold', 'a **‹chữ›**  b'],
        ['a ‹› b', 'bold', 'a **‹›** b'],
        ['**‹chữ›**', 'italic', '***‹chữ›***'],
        ['***‹chữ›***', 'italic', '**‹chữ›**'],
        ['*‹chữ›*', 'bold', '***‹chữ›***'],
        ['‹mã›', 'code', '`‹mã›`'],
        ['‹cũ›', 'strike', '~~‹cũ›~~'],
        ['mở\nTi‹›êu đề', 'h2', 'mở\n## Ti‹›êu đề'],
        ['# Ti‹›êu đề', 'h2', '## Ti‹›êu đề'],
        ['## Ti‹›êu đề', 'h2', 'Ti‹›êu đề'],
        ['## Ti‹›êu đề', 'text', 'Ti‹›êu đề'],
        ['- m‹›ục', 'text', '- m‹›ục'],
        ['‹a\n\nb›\nc', 'bullet', '‹- a\n\n- b›\nc'],
        ['‹a\nb\n›c', 'ordered', '‹1. a\n2. b›\nc'],
        ['‹- a\n- b›', 'ordered', '‹1. a\n2. b›'],
        ['‹1. a\n2. b›', 'ordered', '‹a\nb›'],
        ['‹- a\n  - b›', 'task', '‹- [ ] a\n  - [ ] b›'],
        ['‹a\n\nb›', 'quote', '‹> a\n>\n> b›'],
        ['‹> a\n> b›', 'quote', '‹a\nb›'],
        ['xem ‹tài liệu›', 'link', 'xem [tài liệu](‹https://›)'],
        ['‹https://a.vn/b›', 'link', '[‹›](https://a.vn/b)'],
        ['a\n‹x = 1›\nb', 'block', 'a\n\n```\n‹›x = 1\n```\n\nb'],
        ['‹a ``` b›', 'block', '````\n‹›a ``` b\n````\n'],
        ['*‹a›*\nb', 'rule', '*a*\n\n---‹›\n\nb'],
        ['x ‹= 1› + y', 'block', '```\n‹›x = 1 + y\n```\n'],
        ['a‹›', 'rule', 'a\n\n---‹›\n'],
        [
            'a‹›',
            'table',
            'a\n\n| ‹› |  |  |\n| --- | --- | --- |\n|  |  |  |\n|  |  |  |\n',
        ],
    ])('%j, nút %s', (before, tool, after) => {
        expect(press(before, tool)).toBe(after);
    });
});
