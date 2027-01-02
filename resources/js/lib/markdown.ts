/** <br> ngoài đoạn `mã`; trong `mã` thì giữ nguyên vì đó là chữ */
const BREAK = /(`+)[\s\S]*?\1|<br\s*\/?>/gi;
const LIST = /^\s*(?:[-*]|\d+[.)])\s/;

/** Các dòng của một ô bảng Markdown (repo skills xuống dòng bằng <br>) */
export function cellLines(text: string): string[] {
    return text
        .replace(BREAK, (match, tick?: string) => (tick ? match : '\n'))
        .split('\n');
}

const FENCE = /^\s*(`{3,}|~{3,})/;
const ROW = /^\s*\|/;
/** Dòng gạch dưới tên cột: nội dung có một bảng Markdown, không phải chỉ là chữ có dấu | */
const TABLE = /^\s*\|?\s*:?-{3,}:?\s*(?:\||$)/m;

/** <br> trong một dòng của bảng là xuống dòng trong ô: tách ra thì vỡ bảng, nên để nguyên */
function splitLines(text: string): string[] {
    const table = text.includes('|') && TABLE.test(text);

    return text
        .replace(BREAK, (match, tick: string | undefined, at: number) =>
            tick ||
            (table &&
                ROW.test(text.slice(text.lastIndexOf('\n', at) + 1, at + 1)))
                ? match
                : '\n',
        )
        .split('\n');
}

/**
 * Nội dung một ô bảng, hoặc cả bài viết trong ticket, tài liệu → Markdown nhiều dòng. "1. …<br>2. …" thành danh sách; chữ đứng
 * ngay sau danh sách là đoạn mới, không bị gộp vào bước cuối. Khối mã và bảng giữ nguyên từng dòng.
 */
export function cellToMarkdown(text: string): string {
    const lines = splitLines(text);
    let fence = '';
    let listed = false; // dòng trước thuộc một mục danh sách

    return lines.reduce((out, line, i) => {
        const before = lines[i - 1] ?? '';
        const inCode = fence !== '';
        const mark = FENCE.exec(line)?.[1] ?? '';

        if (inCode) {
            fence = mark.startsWith(fence) && line.trim() === mark ? '' : fence;
        } else {
            fence = mark;
        }

        // Shift+Enter trong một bước: dòng dưới vẫn thuộc bước đó
        const goesOn = listed && /(?: {2,}|\\)$/.test(before);
        const wasListed = listed;
        const now = !inCode && (LIST.test(line) || goesOn);
        listed = now;

        if (i === 0) {
            return line;
        }

        const plain =
            inCode ||
            mark !== '' ||
            FENCE.test(before) ||
            line.trim() === '' ||
            before.trim() === '' ||
            (ROW.test(line) && ROW.test(before));

        return (
            out +
            (plain || (wasListed && now)
                ? '\n'
                : wasListed !== now
                  ? '\n\n'
                  : '  \n') +
            line
        );
    }, '');
}

/** Xuống dòng trong ô của bảng, để component Markdown vẽ thành <br> thật */
export const CELL_BREAK = '\uE000';

/** Sau cellToMarkdown, <br> nằm ngoài `mã` chỉ còn ở trong bảng */
export const markCellBreaks = (markdown: string): string =>
    markdown.replace(BREAK, (match, tick?: string) =>
        tick ? match : CELL_BREAK,
    );

/**
 * Trong ô bảng của repo skills, ">= 8 ký tự" và "[URL]: …" là chữ thường. Markdown đọc dấu > đầu dòng thành trích dẫn (mất dấu),
 * "[x]:" thành khai báo link (mất cả dòng).
 */
export const keepSigns = (markdown: string): string =>
    markdown
        .replace(/^(\s*)>/gm, '$1\\>')
        .replace(/^(\s*)\[([^\]\n]+)\]:/gm, '$1\\[$2\\]:');

/**
 * "1. -": bước không có gì để ghi. Markdown đọc dấu gạch là danh sách con rỗng và vẽ ra một chấm tròn; ở đây nó là chữ.
 * Chỉ dùng lúc hiện ra, không đổi nội dung đưa vào trình soạn thảo.
 */
export function keepDashes(markdown: string): string {
    return markdown.replace(/^(\s*\d+[.)][ \t]+)([-*+])[ \t]*$/gm, '$1\\$2');
}

/** Ô để trống trong bảng của repo skills ghi "—" */
export function isBlank(text: string | null | undefined): boolean {
    return !text || /^[\s—–-]*$/.test(text);
}

/**
 * Markdown từ trình soạn thảo → nội dung một ô bảng (ngược với cellToMarkdown): một dòng trống giữa đoạn và danh sách,
 * dấu ngắt dòng cứng ("  " hoặc "\" cuối dòng) đều chỉ là xuống dòng. Server đổi xuống dòng thành <br>.
 */
export function markdownToCell(markdown: string): string {
    return (
        markdown
            .replace(/(?: {2,}|\\)\n/g, '\n')
            .replace(/\n{2,}/g, '\n')
            // ngược với keepSigns
            .replace(/^([ \t]*)(?:&gt;|\\>)/gm, '$1>')
            .replace(/^([ \t]*)\\\[([^\]\n]+?)\\\]:/gm, '$1[$2]:')
            .trim()
    );
}

/**
 * Nội dung gửi lên của một ô soạn bằng trình soạn thảo. Người dùng không sửa gì thì gửi lại nguyên chữ gốc: đổi qua lại
 * Markdown làm mất dòng trống (<br><br>) của file repo skills, lưu form sẽ âm thầm đổi ô không ai đụng tới (gặp 22-12-2026
 * khi thử tm sync pull).
 */
export function keepCell(
    markdown: string,
    original: string | null | undefined,
): string {
    const text = markdownToCell(markdown);

    return original &&
        !isBlank(original) &&
        text === markdownToCell(cellToMarkdown(original))
        ? original
        : text;
}
