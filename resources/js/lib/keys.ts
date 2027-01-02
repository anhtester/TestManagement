/** Máy Apple: phím lệnh là ⌘ (Meta), phím Ctrl để dành cho hệ điều hành */
export const isMac =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad/.test(navigator.userAgent);

/**
 * Đúng phím lệnh của máy: ⌘ trên Mac, Ctrl ở máy khác. Trên Mac, Ctrl+E, Ctrl+B, Ctrl+K là phím di chuyển con trỏ, xoá tới cuối
 * dòng có sẵn trong mọi ô nhập, app không được chiếm.
 */
export function commandKey(
    e: Pick<KeyboardEvent, 'ctrlKey' | 'metaKey'>,
    mac = isMac,
): boolean {
    return mac ? e.metaKey && !e.ctrlKey : e.ctrlKey && !e.metaKey;
}

/** Tên phím tắt viết kiểu "Ctrl+B" đổi sang cách viết của Mac: ⌘B, ⌘ Enter, làm lại là ⇧⌘Z */
export function keyText(text: string, mac = isMac): string {
    return mac && text.includes('Ctrl')
        ? text
              .replace(/Ctrl ?\+ ?Y\b/g, '⇧⌘Z')
              .replace(/Ctrl(?: ?\+ ?| )(\w+)/g, (_, key: string) =>
                  key.length > 1 ? `⌘ ${key}` : `⌘${key}`,
              )
        : text;
}
