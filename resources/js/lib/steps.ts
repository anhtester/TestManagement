import { cellLines, isBlank } from '@/lib/markdown';

export type Step = { no: string; text: string; expected: string | null };

const NUMBERED = /^\s*(\d+)[.)]\s+(.*)$/;

/** "1. …<br>2. …" → từng mục; dòng không đánh số thuộc mục đứng trước. head: phần đứng trước mục đầu tiên */
function numbered(text: string | null): {
    head: string;
    items: Map<string, string>;
} {
    const items = new Map<string, string>();
    let head = '';
    let last = '';

    for (const line of isBlank(text) ? [] : cellLines(text ?? '')) {
        const m = NUMBERED.exec(line);

        if (m) {
            last = m[1];
            items.set(last, m[2]);
        } else if (last) {
            items.set(last, `${items.get(last)}\n${line}`);
        } else {
            head += `${line}\n`;
        }
    }

    return { head: head.trim(), items };
}

/**
 * Ghép Test Steps với Expected Result cùng số thứ tự để chấm từng bước. Bước không đánh số thì trả null: hiện nguyên văn.
 * rest: phần Expected không gắn được vào bước nào.
 */
export function pairSteps(
    steps: string | null,
    expected: string | null,
): { head: string; steps: Step[]; rest: string } | null {
    const left = numbered(steps);

    if (left.items.size === 0) {
        return null;
    }

    const right = numbered(expected);
    const rest = [
        right.head,
        ...[...right.items]
            .filter(([no]) => !left.items.has(no))
            .map(([no, text]) => `${no}. ${text}`),
    ];

    return {
        head: left.head,
        steps: [...left.items].map(([no, text]) => ({
            no,
            text,
            expected: right.items.get(no) ?? null,
        })),
        rest: rest.filter(Boolean).join('\n'),
    };
}
