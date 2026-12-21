export type DiffPart = { type: 'same' | 'del' | 'ins'; text: string };

const TOKEN = /\s+|[\p{L}\p{M}\p{N}_]+|[^\s\p{L}\p{M}\p{N}_]/gu;

/** Quá cỡ này thì không so từng từ, chỉ hiện cả đoạn cũ và cả đoạn mới */
const MAX_CELLS = 2_000_000;

/** So hai đoạn chữ theo từng từ (dãy con chung dài nhất) */
export function diffWords(before: string, after: string): DiffPart[] {
    const a = before.match(TOKEN) ?? [];
    const b = after.match(TOKEN) ?? [];
    let start = 0;
    let endA = a.length;
    let endB = b.length;

    while (start < endA && start < endB && a[start] === b[start]) {
        start++;
    }

    while (endA > start && endB > start && a[endA - 1] === b[endB - 1]) {
        endA--;
        endB--;
    }

    const parts: DiffPart[] = [];
    const push = (type: DiffPart['type'], text: string) => {
        const last = parts.at(-1);

        if (text === '') {
            return;
        }

        if (last?.type === type) {
            last.text += text;
        } else {
            parts.push({ type, text });
        }
    };

    push('same', a.slice(0, start).join(''));

    const x = a.slice(start, endA);
    const y = b.slice(start, endB);

    if (x.length * y.length > MAX_CELLS) {
        push('del', x.join(''));
        push('ins', y.join(''));
    } else {
        // length[i][j]: độ dài dãy chung của x từ i và y từ j
        const width = y.length + 1;
        const length = new Uint32Array((x.length + 1) * width);

        for (let i = x.length - 1; i >= 0; i--) {
            for (let j = y.length - 1; j >= 0; j--) {
                length[i * width + j] =
                    x[i] === y[j]
                        ? length[(i + 1) * width + j + 1] + 1
                        : Math.max(
                              length[(i + 1) * width + j],
                              length[i * width + j + 1],
                          );
            }
        }

        let i = 0;
        let j = 0;

        while (i < x.length || j < y.length) {
            if (i < x.length && j < y.length && x[i] === y[j]) {
                push('same', x[i]);
                i++;
                j++;
            } else if (
                j >= y.length ||
                (i < x.length &&
                    length[(i + 1) * width + j] >= length[i * width + j + 1])
            ) {
                push('del', x[i++]);
            } else {
                push('ins', y[j++]);
            }
        }
    }

    push('same', a.slice(endA).join(''));

    return parts;
}
