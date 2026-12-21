/** Bỏ dấu và hoa thường: gõ "dang nhap" vẫn ra "Đăng nhập" */
export function plain(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .replace(/đ/gi, 'd')
        .toLowerCase();
}

/** Khớp khi mọi từ đã gõ đều có trong một trong các đoạn chữ, không cần đúng thứ tự */
export function matches(
    query: string,
    ...texts: (string | null | undefined)[]
): boolean {
    const haystack = plain(texts.filter(Boolean).join(' '));

    return plain(query)
        .split(/\s+/)
        .every((word) => haystack.includes(word));
}
