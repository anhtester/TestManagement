/** Hai địa chỉ mở cùng một trang: khác nhau ở dấu / cuối tên miền hay cách mã hoá chữ có dấu thì vẫn là một */
function samePage(a: string, b: string): boolean {
    try {
        return new URL(a).href === new URL(b).href;
    } catch {
        return a === b;
    }
}

/**
 * Địa chỉ mà một link phải mở, theo chữ đang hiện: chữ là một địa chỉ web hay email thì mở đúng địa chỉ đó, không mở địa chỉ
 * ẩn khác đi (người dùng báo 30-12-2026: sửa chữ …/abc thành …/1abc mà bấm vào vẫn ra …/abc). Chữ khác, và địa chỉ rút gọn
 * bằng dấu …, thì giữ địa chỉ của link.
 */
export function hrefOf(label: string, href: string): string {
    const text = label.trim();

    if (/(?:…|\.{3})$/.test(text)) {
        return href;
    }

    if (/^https?:\/\/[^\s/]\S*$/i.test(text)) {
        return samePage(text, href) ? href : text;
    }

    if (/^mailto:/i.test(href) && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(text)) {
        return href.slice(7).split('?', 1)[0] === text
            ? href
            : `mailto:${text}`;
    }

    return href;
}
