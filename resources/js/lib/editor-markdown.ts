import { hrefOf } from '@/lib/href';

/**
 * Cầu nối giữa trình soạn thảo (Tiptap) và Markdown lưu trong cơ sở dữ liệu.
 *
 * Markdown này còn được AI agent đọc qua API / MCP, được tìm kiếm và so khớp mã (CRM_LOGIN_TC_001, @Họ Tên), nên phải
 * sạch như người viết tay: thư viện hay thêm "\_" và "&lt;" vào chữ thường, ở đây gỡ ra khi gỡ là an toàn.
 */

/** Khối mã và `mã` trong câu: giữ nguyên từng ký tự */
const CODE =
    /(^ {0,3}(`{3,}|~{3,})[\s\S]*?^ {0,3}\2[^\n]*$|(`+)(?!`)[\s\S]*?[^`]\3(?!`))/gm;

/** Áp dụng cho phần ngoài mã */
function outsideCode(text: string, change: (part: string) => string): string {
    let out = '';
    let at = 0;

    for (const match of text.matchAll(CODE)) {
        out += change(text.slice(at, match.index)) + match[0];
        at = match.index + match[0].length;
    }

    return out + change(text.slice(at));
}

/** Markdown đã lưu → đưa vào trình soạn thảo. Thẻ HTML trong dữ liệu là chữ, không phải định dạng, nên phải còn nguyên. */
export function toEditor(markdown: string): string {
    return outsideCode(markdown.replace(/\r\n?/g, '\n'), (part) =>
        part.replace(/<(?!https?:\/\/[^\s<>]+>)/g, '&lt;'),
    );
}

/**
 * Link mà chữ hiện ra là một địa chỉ khác với địa chỉ ẩn (dữ liệu lưu trước 30-12-2026): lấy theo chữ đang hiện, viết thành
 * địa chỉ trần.
 */
export function fixLinks(markdown: string): string {
    return outsideCode(markdown, (part) =>
        part.replace(
            /(?<![!\\])\[((?:\\.|[^\]\\])+)\]\(((?:https?:\/\/|mailto:)[^\s()]+)\)/g,
            (link, label: string, url: string) => {
                const text = label.replace(/\\(.)/g, '$1');

                return text === url || hrefOf(text, url) !== url ? text : link;
            },
        ),
    );
}

/** Trình soạn thảo → Markdown để lưu */
export function fromEditor(markdown: string): string {
    // link mà chữ hiện ra chính là địa chỉ: để địa chỉ trần
    return outsideCode(fixLinks(markdown), (part) =>
        part
            // email trình soạn thảo tự đổi thành link mailto: để chữ trần như người dùng gõ
            .replace(
                /(?<!!)\[([^\]\\]+@[^\]\\]+)\]\(mailto:([^\s()]+)\)/g,
                (link, label: string, mail: string) =>
                    label === mail ? label : link,
            )
            // gạch dưới giữa hai chữ, số không bao giờ là in nghiêng
            .replace(/(?<=[\p{L}\p{N}])((?:\\_)+)(?=[\p{L}\p{N}])/gu, (run) =>
                run.replaceAll('\\', ''),
            )
            // [chữ] không theo sau bởi ( [ : thì không phải link; trừ ô tick [ ] [x]
            .replace(
                /\\\[((?:[^[\]\\\n]|\\_)*)\\\](?![([:])/g,
                (whole, inner: string) =>
                    /^[ xX]?$/.test(inner) ? whole : `[${inner}]`,
            )
            // dấu \ trước chữ, số là ký tự thường: C:\temp
            .replace(/\\\\(?=[\p{L}\p{N}])/gu, '\\')
            .replace(/&lt;/g, '<')
            // đứng đầu dòng thì > là trích dẫn, phải giữ &gt;
            .replace(/&gt;/g, (entity, at: number, all: string) =>
                /(?:^|\n)[ \t]*$/.test(all.slice(0, at)) ? entity : '>',
            )
            // &amp;lt; là người viết gõ đúng chữ "&lt;": giữ nguyên để không biến thành <
            .replace(/&amp;(?!(?:#\d+|#x[\da-f]+|[a-z][a-z\d]*);)/gi, '&'),
    )
        .replace(/[ \t]*\n$/g, '\n')
        .replace(/^\n+|\s+$/g, '');
}
