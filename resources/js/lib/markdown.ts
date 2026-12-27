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
    return markdown
        .replace(/(?: {2,}|\\)\n/g, '\n')
        .replace(/\n{2,}/g, '\n')
        .trim();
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
