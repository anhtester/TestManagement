import { Extension } from '@tiptap/react';
import type { Mark, Node } from '@tiptap/pm/model';
import { Plugin } from '@tiptap/pm/state';
import type { EditorState, Transaction } from '@tiptap/pm/state';
import { hrefOf } from '@/lib/href';

type LinkRange = {
    from: number;
    to: number;
    text: string;
    mark: Mark;
    /** Chữ thường viết liền ngay sau link, không cách */
    tail: string;
};

/** Mọi link trong bài; một link có chữ đậm ở giữa là nhiều nút chữ nhưng vẫn là một link */
function linksIn(doc: Node): LinkRange[] {
    const links: LinkRange[] = [];

    doc.descendants((block, pos) => {
        if (!block.isTextblock) {
            return true;
        }

        let last: LinkRange | null = null;

        block.forEach((child, offset) => {
            const from = pos + 1 + offset;
            const mark = child.marks.find((m) => m.type.name === 'link');
            const text = child.text ?? '';

            if (!mark) {
                if (last && last.to === from && !child.marks.length) {
                    last.tail = /^\S+/.exec(text)?.[0] ?? '';
                }

                last = null;
            } else if (last && last.mark.eq(mark)) {
                last.text += text;
                last.to = from + child.nodeSize;
            } else {
                last = {
                    from,
                    to: from + child.nodeSize,
                    text,
                    mark,
                    tail: '',
                };
                links.push(last);
            }
        });

        return false;
    });

    return links;
}

/** Phần https:// của địa chỉ khi chữ hiện ra là chính địa chỉ đó bỏ phần đầu: example.com → http:// */
const schemeOf = (text: string, href: string): string | null =>
    href.endsWith(text) &&
    /^(https?:\/\/|mailto:)?$/i.test(href.slice(0, -text.length || undefined))
        ? href.slice(0, href.length - text.length)
        : null;

/**
 * Link mà chữ hiện ra chính là địa chỉ: sửa chữ thì địa chỉ đi theo. Không có bước này thì chữ là …/1abc mà bấm vào vẫn mở
 * …/abc (người dùng báo 30-12-2026). Link có tên riêng ("hướng dẫn") thì giữ địa chỉ.
 */
export function syncLinks(
    before: EditorState,
    state: EditorState,
): Transaction | null {
    const own = new Map<string, string>();

    for (const { text, mark } of linksIn(before.doc)) {
        const scheme = schemeOf(text, String(mark.attrs.href));

        if (scheme !== null) {
            own.set(String(mark.attrs.href), scheme);
        }
    }

    const tr = state.tr;

    for (const { from, to, text, mark, tail } of linksIn(state.doc)) {
        const href = String(mark.attrs.href);
        const scheme = own.get(href);
        // dán chữ vào cuối địa chỉ: phần vừa dán nằm ngoài link nhưng vẫn là địa chỉ
        const more =
            scheme !== undefined && /^[\p{L}\p{N}/?#&=%_~-]/u.test(tail)
                ? tail.replace(/[.,;:!?'")\]]+$/, '')
                : '';
        // gõ dấu cách vào giữa: chỉ phần trước dấu cách còn là địa chỉ
        const head = scheme === undefined ? text : text.split(/\s/, 1)[0];
        const label = head === text ? text + more : head;
        let next = hrefOf(label, href);

        if (
            next === href &&
            scheme &&
            label + '' !== '' &&
            /^[^\s:/@]+(?:\.[^\s:/@]+)+(?:[:/?#]\S*)?$/.test(label)
        ) {
            next = scheme + label; // example.com gõ không có https://
        }

        if (next === href && label === text) {
            continue;
        }

        const end = from + label.length;
        tr.removeMark(from, Math.max(to, end), mark.type);

        if (label !== '') {
            tr.addMark(
                from,
                end,
                mark.type.create({ ...mark.attrs, href: next }),
            );
        }
    }

    return tr.docChanged ? tr : null;
}

export const LinkFollowsText = Extension.create({
    name: 'linkFollowsText',
    addProseMirrorPlugins: () => [
        new Plugin({
            appendTransaction: (transactions, before, state) =>
                transactions.some((tr) => tr.docChanged)
                    ? syncLinks(before, state)
                    : null,
        }),
    ],
});
