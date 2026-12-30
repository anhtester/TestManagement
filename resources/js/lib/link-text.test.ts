import { MarkdownManager } from '@tiptap/markdown';
import { getSchema } from '@tiptap/core';
import { EditorState } from '@tiptap/pm/state';
import type { Transaction } from '@tiptap/pm/state';
import StarterKit from '@tiptap/starter-kit';
import { describe, expect, it } from 'vite-plus/test';
import { fixLinks, fromEditor, toEditor } from './editor-markdown';
import { hrefOf } from './href';
import { syncLinks } from './link-text';

const extensions = [StarterKit.configure({ link: { autolink: true } })];
const manager = new MarkdownManager({ extensions });
const schema = getSchema(extensions);

/** Mở Markdown, làm một thao tác sửa, lưu lại */
function edit(
    markdown: string,
    change: (state: EditorState, at: (text: string) => number) => Transaction,
): string {
    const doc = schema.nodeFromJSON(manager.parse(toEditor(markdown)));
    const before = EditorState.create({ doc });
    const at = (text: string) => before.doc.textContent.indexOf(text) + 1;
    const after = before.apply(change(before, at));
    const sync = syncLinks(before, after);
    const done = sync ? after.apply(sync) : after;

    return fromEditor(manager.serialize(done.doc.toJSON()));
}

const URL = 'http://localhost:3000/products/abc';

describe('sửa chữ của link', () => {
    it('chèn vào giữa địa chỉ thì link mở địa chỉ mới', () => {
        expect(
            edit(`Gửi GET ${URL}`, (s, at) => s.tr.insertText('1', at('abc'))),
        ).toBe('Gửi GET http://localhost:3000/products/1abc');
    });

    it('dán chữ thường vào cuối địa chỉ', () => {
        expect(
            edit(`Gửi GET ${URL}`, (s, at) =>
                s.tr
                    .delete(at('abc'), at('abc') + 3)
                    .insert(at('abc'), schema.text('1.1')),
            ),
        ).toBe('Gửi GET http://localhost:3000/products/1.1');
    });

    it('gõ dấu cách vào giữa: phần sau không còn là link', () => {
        expect(
            edit(`Mở ${URL}`, (s, at) => s.tr.insertText(' ', at('abc'))),
        ).toBe('Mở http://localhost:3000/products/ abc');
    });

    it('địa chỉ không có https://, và email', () => {
        expect(
            edit('Xem [example.com](http://example.com)', (s, at) =>
                s.tr.insertText('.vn', at('com') + 3),
            ),
        ).toBe('Xem [example.com.vn](http://example.com.vn)');
        expect(
            edit('Gửi [a@b.com](mailto:a@b.com)', (s, at) =>
                s.tr.insertText('x', at('a@b')),
            ),
        ).toBe('Gửi xa@b.com');
    });

    it('link có tên riêng giữ địa chỉ; sửa chỗ khác không đụng tới link', () => {
        expect(
            edit('Xem [hướng dẫn](https://example.com/a)', (s, at) =>
                s.tr.insertText(' mới', at('dẫn') + 3),
            ),
        ).toBe('Xem [hướng dẫn mới](https://example.com/a)');
        expect(
            edit(`Mở ${URL}, rồi (xem [abc.vn](https://x.com/1)).`, (s) =>
                s.tr.insertText('A', 1),
            ),
        ).toBe(`AMở ${URL}, rồi (xem [abc.vn](https://x.com/1)).`);
    });
});

describe('dữ liệu cũ có chữ khác địa chỉ', () => {
    it('lấy theo chữ đang hiện', () => {
        expect(
            fixLinks(
                'GET [http://localhost:3000/products/1abc](http://localhost:3000/products/abc) và `[http://a.vn](http://b.vn)`',
            ),
        ).toBe(
            'GET http://localhost:3000/products/1abc và `[http://a.vn](http://b.vn)`',
        );
    });

    it('không đụng link đúng, link rút gọn, dấu / cuối', () => {
        for (const [label, href] of [
            ['hướng dẫn', 'https://a.vn/x'],
            ['https://a.vn', 'https://a.vn/'],
            ['https://a.vn/rat-dai…', 'https://a.vn/rat-dai-lam'],
            ['https://a.vn/...', 'https://a.vn/rat-dai-lam'],
            ['a.vn', 'https://a.vn/x'],
        ]) {
            expect(hrefOf(label, href)).toBe(href);
            expect(fixLinks(`[${label}](${href})`)).toBe(`[${label}](${href})`);
        }
    });
});
