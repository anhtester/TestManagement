import { TaskItem, TaskList } from '@tiptap/extension-list';
import { TableKit } from '@tiptap/extension-table';
import { MarkdownManager } from '@tiptap/markdown';
import StarterKit from '@tiptap/starter-kit';
import { describe, expect, it } from 'vite-plus/test';
import { fromEditor, toEditor } from './editor-markdown';

const manager = new MarkdownManager({
    extensions: [StarterKit, TableKit, TaskList, TaskItem],
});
const trip = (markdown: string) =>
    fromEditor(manager.serialize(manager.parse(toEditor(markdown))));

describe('mở trong trình soạn thảo rồi lưu lại', () => {
    it.each([
        'Test case CRM_LOGIN_TC_001 của user_name_x',
        'Nhờ @Nguyễn Văn A xem giúp',
        'Gõ <TOKEN> và <script>alert(1)</script> vào ô',
        'a < b, c > d & e',
        'File ở C:\\temp\\moi [bản nháp]',
        'Xem https://example.com/a_b nhé',
        'Xem [hướng dẫn](https://example.com/a_b)',
        '**Đậm** và *nghiêng* và ~~bỏ~~ và `mã_có_gạch <b>`',
        '# Một\n\n## Hai\n\n### Ba',
        '- a\n- b\n  - c\n\n1. x\n2. y',
        '- [ ] việc\n- [x] xong',
        '> trích dẫn\n\n---\n\nhết',
        '```json\n{"a_b": "<x>", "c": "&lt;"}\n```',
        'dòng 1\ndòng 2',
    ])('giữ nguyên %j', (markdown) => {
        expect(trip(markdown)).toBe(markdown);
    });

    it('lưu nhiều lần không đổi thêm gì', () => {
        for (const markdown of [
            '| A | B |\n| --- | --- |\n| CRM_TC_1 | a < b |',
            '_nghiêng_ và __đậm__',
            '&gt; không phải trích dẫn',
            'gõ đúng chữ &amp;lt; này',
            '2 * 3 * 4 và *sao*',
            '\\# không phải tiêu đề',
        ]) {
            const once = trip(markdown);
            expect(trip(once)).toBe(once);
        }
    });

    it('dấu > ở đầu dòng vẫn là chữ, không thành trích dẫn', () => {
        expect(trip('&gt; 5 giây')).toBe('&gt; 5 giây');
    });
    it('email tự thành link mailto: thì về chữ trần', () => {
        expect(
            fromEditor(
                'Gõ [qa@example.com](mailto:qa@example.com) rồi [hỏi](mailto:a@b.c)',
            ),
        ).toBe('Gõ qa@example.com rồi [hỏi](mailto:a@b.c)');
    });
});
