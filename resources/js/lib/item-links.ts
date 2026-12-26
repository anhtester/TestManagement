/**
 * Mã của hệ thống viết trong nội dung (REQ, TC, AMB, RISK, ticket, lần chạy, job) thành link tới đúng mục, để đi qua lại
 * giữa các trang mà không phải chép mã đi tìm (người dùng yêu cầu 27-12-2026).
 */
export type LinkContext = {
    project: string;
    requirements: boolean;
    testCases: boolean;
};

export type Piece = { text: string; href: string | null };

const NOTES = { AMB: 'ambiguities', RISK: 'risks' } as const;
const RUNS = { R: 'run', A: 'automation', J: 'job' } as const;

/** Địa chỉ của một mã trong dự án đang mở; null: không phải mã của dự án này, hoặc người xem không có quyền mở */
export function itemPath(code: string, at: LinkContext): string | null {
    const root = `/projects/${at.project}`;

    if (code.startsWith('REQ-')) {
        return at.requirements ? `${root}/requirements?open=${code}` : null;
    }

    const note = /^(AMB|RISK)-/.exec(code)?.[1] as keyof typeof NOTES;

    if (note) {
        return at.requirements
            ? `${root}/requirements/${NOTES[note]}?open=${code}`
            : null;
    }

    if (code.startsWith(`${at.project}_`)) {
        return at.testCases ? `${root}/test-cases?open=${code}` : null;
    }

    const own = code.startsWith(`${at.project}-`)
        ? /^([RAJ]?)\d+$/.exec(code.slice(at.project.length + 1))
        : null;

    if (!own) {
        return null;
    }

    const kind = own[1] as keyof typeof RUNS | '';

    if (kind === '') {
        return `${root}/ticket/${code}`;
    }

    return at.testCases ? `${root}/${RUNS[kind]}/${code}` : null;
}

const WORD = '[A-Z][A-Z0-9]*';

/** Tách một đoạn chữ thành phần thường và phần là mã. Mã nằm trong đường dẫn, tên file thì không tính. */
export function splitItems(text: string, at: LinkContext): Piece[] {
    const pattern = new RegExp(
        `(?<![\\w/.#-])(?:(?:REQ|AMB|RISK)(?:-[A-Z0-9]+)+-\\d+|${WORD}_${WORD}_TC_\\d+|${at.project}-[RAJ]?\\d+)(?![\\w/-]|\\.\\w)`,
        'g',
    );
    const pieces: Piece[] = [];
    let from = 0;

    for (const match of text.matchAll(pattern)) {
        const href = itemPath(match[0], at);

        if (href) {
            if (match.index > from) {
                pieces.push({
                    text: text.slice(from, match.index),
                    href: null,
                });
            }

            pieces.push({ text: match[0], href });
            from = match.index + match[0].length;
        }
    }

    if (from < text.length) {
        pieces.push({ text: text.slice(from), href: null });
    }

    return pieces;
}

type Node = {
    type: string;
    tagName?: string;
    value?: string;
    properties?: Record<string, unknown>;
    children?: Node[];
};

/** Plugin rehype: đổi mã trong cây HTML đã lọc thành link; bỏ qua chữ đã nằm trong link và khối mã */
export function rehypeItemLinks(at: LinkContext | null) {
    const walk = (node: Node) => {
        node.children = node.children?.flatMap((child) => {
            if (child.type === 'text' && at) {
                return splitItems(child.value ?? '', at).map(
                    ({ text, href }): Node =>
                        href
                            ? {
                                  type: 'element',
                                  tagName: 'a',
                                  properties: { href },
                                  children: [{ type: 'text', value: text }],
                              }
                            : { type: 'text', value: text },
                );
            }

            if (child.tagName !== 'a' && child.tagName !== 'pre') {
                walk(child);
            }

            return child;
        });
    };

    return (tree: unknown) => {
        if (at) {
            walk(tree as Node);
        }
    };
}
