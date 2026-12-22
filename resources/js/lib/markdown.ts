/** <br> ngoài đoạn `mã`; trong `mã` thì giữ nguyên vì đó là chữ */
const BREAK = /(`+)[\s\S]*?\1|<br\s*\/?>/gi;
const LIST = /^\s*(?:[-*]|\d+[.)])\s/;

/** Các dòng của một ô bảng Markdown (repo skills xuống dòng bằng <br>) */
export function cellLines(text: string): string[] {
    return text
        .replace(BREAK, (match, tick?: string) => (tick ? match : '\n'))
        .split('\n');
}

/**
 * Nội dung một ô bảng → Markdown nhiều dòng. "1. …<br>2. …" thành danh sách; chữ đứng ngay sau danh sách là đoạn mới,
 * không bị gộp vào bước cuối.
 */
export function cellToMarkdown(text: string): string {
    const lines = cellLines(text);

    return lines.reduce((out, line, i) => {
        if (i === 0) {
            return line;
        }

        const before = LIST.test(lines[i - 1]);
        const now = LIST.test(line);

        return out + (before !== now ? '\n\n' : now ? '\n' : '  \n') + line;
    }, '');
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
    return markdown
        .replace(/(?: {2,}|\\)\n/g, '\n')
        .replace(/\n{2,}/g, '\n')
        .trim();
}
