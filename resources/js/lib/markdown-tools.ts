/** Nút định dạng khi gõ thẳng Markdown: thêm hoặc gỡ cú pháp quanh chỗ đang chọn, không đụng tới phần còn lại. */

const MARKS = { bold: '**', italic: '*', strike: '~~', code: '`' } as const;

/** Phần đầu dòng của tiêu đề và danh sách */
const PREFIX = /^(\s*)(?:#{1,6} |[-*+] \[[ xX]\] |[-*+] |\d+[.)] )?/;

const LINES = {
    text: { has: /^(?!\s*#{1,6} )/, add: () => '' },
    h1: { has: /^\s*# /, add: () => '# ' },
    h2: { has: /^\s*## /, add: () => '## ' },
    h3: { has: /^\s*### /, add: () => '### ' },
    bullet: { has: /^\s*[-*+] (?!\[[ xX]\] )/, add: () => '- ' },
    ordered: { has: /^\s*\d+[.)] /, add: (n: number) => `${n}. ` },
    task: { has: /^\s*[-*+] \[[ xX]\] /, add: () => '- [ ] ' },
} as const;

export type MarkdownTool =
    | keyof typeof MARKS
    | keyof typeof LINES
    | 'link'
    | 'quote'
    | 'block'
    | 'table'
    | 'rule';

/** Thay đoạn [from, to) bằng text, rồi chọn đoạn [start, end) của nội dung mới */
export type MarkdownEdit = {
    from: number;
    to: number;
    text: string;
    start: number;
    end: number;
};

/** Số ký tự c liền nhau tính từ at theo chiều step */
function run(value: string, at: number, step: 1 | -1, c: string): number {
    let count = 0;

    while (value[at + count * step] === c) {
        count++;
    }

    return count;
}

function mark(
    value: string,
    from: number,
    to: number,
    sign: string,
): MarkdownEdit {
    // "**chữ **" không thành chữ đậm: khoảng trắng hai đầu để ở ngoài
    const picked = value.slice(from, to);

    if (picked.trim() !== '') {
        from += picked.length - picked.trimStart().length;
        to -= picked.length - picked.trimEnd().length;
    }

    const inner = value.slice(from, to);
    const size = sign.length;
    const before = run(value, from - 1, -1, sign[0]);
    const after = run(value, to, 1, sign[0]);
    // * và ** dùng chung ký tự: một hoặc ba dấu sao mới có phần nghiêng, từ hai dấu mới có phần đậm
    const has = (count: number) =>
        sign === '*' ? count % 2 === 1 : count >= size;

    if (inner !== '' && has(before) && has(after)) {
        return {
            from: from - size,
            to: to + size,
            text: inner,
            start: from - size,
            end: to - size,
        };
    }

    const head = run(inner, 0, 1, sign[0]);
    const tail = run(inner, inner.length - 1, -1, sign[0]);

    if (inner.length > size * 2 && has(head) && has(tail)) {
        const text = inner.slice(size, -size);

        return { from, to, text, start: from, end: from + text.length };
    }

    return {
        from,
        to,
        text: sign + inner + sign,
        start: from + size,
        end: to + size,
    };
}

/** Nới vùng chọn ra trọn dòng */
function wholeLines(value: string, from: number, to: number) {
    const start = value.lastIndexOf('\n', from - 1) + 1;
    // chọn tới đầu dòng sau thì không tính dòng đó
    const last = to > from && value[to - 1] === '\n' ? to - 1 : to;
    const end = value.indexOf('\n', last);

    return { start, end: end < 0 ? value.length : end };
}

function lines(
    value: string,
    from: number,
    to: number,
    change: (all: string[]) => string[],
): MarkdownEdit {
    const at = wholeLines(value, from, to);
    const before = value.slice(at.start, at.end);
    const text = change(before.split('\n')).join('\n');
    const caret = Math.max(at.start, from + text.length - before.length);

    return {
        from: at.start,
        to: at.end,
        text,
        // chưa chọn gì thì con trỏ đứng nguyên chỗ trong câu
        start: from === to ? caret : at.start,
        end: from === to ? caret : at.start + text.length,
    };
}

/** Khối riêng: có một dòng trống trước và sau. caret: chỗ đặt con trỏ, tính từ đầu khối */
function block(
    value: string,
    from: number,
    to: number,
    text: string,
    caret: number,
): MarkdownEdit {
    const before = value.slice(0, from);
    const after = value.slice(to);
    const gap = (breaks: number) => '\n'.repeat(Math.max(0, 2 - breaks));
    const lead =
        before.trim() === '' ? '' : gap(/\n*$/.exec(before)![0].length);
    const trail =
        after.trim() === '' ? '\n' : gap(/^\n*/.exec(after)![0].length);
    const start = from + lead.length + caret;

    return { from, to, text: lead + text + trail, start, end: start };
}

export function markdownEdit(
    value: string,
    from: number,
    to: number,
    tool: MarkdownTool,
): MarkdownEdit {
    const picked = value.slice(from, to);
    // khối mới đứng sau dòng đang gõ, không cắt đôi dòng đó
    const below = wholeLines(value, from, to).end;

    if (tool in MARKS) {
        return mark(value, from, to, MARKS[tool as keyof typeof MARKS]);
    }

    if (tool in LINES) {
        const { has, add } = LINES[tool as keyof typeof LINES];

        return lines(value, from, to, (all) => {
            const filled = (line: string) =>
                line.trim() !== '' || all.length === 1;
            const off =
                tool !== 'text' &&
                all.filter(filled).every((line) => has.test(line));
            let n = 0;

            return all.map((line) =>
                !filled(line) || (tool === 'text' && has.test(line))
                    ? line
                    : line.replace(
                          PREFIX,
                          (_, indent: string) => indent + (off ? '' : add(++n)),
                      ),
            );
        });
    }

    switch (tool) {
        case 'quote':
            return lines(value, from, to, (all) =>
                all.every((line) => line.startsWith('>'))
                    ? all.map((line) => line.replace(/^> ?/, ''))
                    : all.map((line) => (line === '' ? '>' : `> ${line}`)),
            );
        case 'link': {
            const isUrl = /^(https?:\/\/|mailto:)\S+$/.test(picked);
            const url = isUrl ? picked : 'https://';
            const label = isUrl ? '' : picked;
            const text = `[${label}](${url})`;
            // có chữ rồi thì chọn sẵn địa chỉ để gõ đè, chưa có chữ thì con trỏ ở chỗ chữ
            const start = label === '' ? from + 1 : from + label.length + 3;

            return {
                from,
                to,
                text,
                start,
                end: label === '' ? start : start + url.length,
            };
        }
        case 'block': {
            const at = wholeLines(value, from, to);
            const code = value.slice(at.start, at.end);
            const longest = Math.max(
                2,
                ...[...code.matchAll(/`+/g)].map((m) => m[0].length),
            );
            const fence = '`'.repeat(longest + 1);

            return block(
                value,
                at.start,
                at.end,
                `${fence}\n${code.replace(/^\n+|\n+$/g, '')}\n${fence}`,
                fence.length + 1,
            );
        }
        case 'rule':
            return block(value, below, below, '---', 3);
        default:
            return block(
                value,
                below,
                below,
                '|  |  |  |\n| --- | --- | --- |\n|  |  |  |\n|  |  |  |',
                2,
            );
    }
}

/** Đưa thay đổi vào ô chữ như người dùng tự gõ, để Ctrl+Z hoàn tác được */
export function applyMarkdownTool(
    el: HTMLTextAreaElement,
    tool: MarkdownTool,
): void {
    const edit = markdownEdit(
        el.value,
        el.selectionStart,
        el.selectionEnd,
        tool,
    );
    el.focus();
    el.setSelectionRange(edit.from, edit.to);

    const typed =
        edit.text === ''
            ? edit.from === edit.to || document.execCommand('delete')
            : document.execCommand('insertText', false, edit.text);

    if (!typed) {
        el.setRangeText(edit.text, edit.from, edit.to, 'end');
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }

    el.setSelectionRange(edit.start, edit.end);
}
