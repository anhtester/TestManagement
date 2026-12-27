import { router } from '@inertiajs/react';

/** Ô mang nội dung người dùng nhập. Bỏ qua ô tìm, ô mật khẩu (gõ lại được) và ô chỉ để xem. */
const FIELDS = [
    // aria-hidden: ô tick ngầm Radix chèn thêm sau khi mở, giá trị đã đọc ở button[role=checkbox]
    // data-no-guard: ô nằm trong khung form nhưng không thuộc nội dung cần lưu
    'input:not([data-no-guard], [aria-hidden=true], [type=hidden], [type=password], [type=search], [role=combobox], [cmdk-input], [readonly], :disabled)',
    'textarea:not([readonly], :disabled, [aria-hidden=true])',
    '[contenteditable=true]',
    'button[aria-pressed]:not(.editor *)',
    'button:is([role=combobox], [role=checkbox], [role=switch], [role=radio]):not(:disabled)',
].join(',');

/** Giá trị các ô lúc này, để so xem người dùng đã nhập gì chưa */
export function draftOf(root: Element): string[] {
    return [...root.querySelectorAll<HTMLElement>(FIELDS)].map((el) => {
        if (el instanceof HTMLInputElement) {
            return el.type === 'checkbox' || el.type === 'radio'
                ? String(el.checked)
                : el.value;
        }

        return el instanceof HTMLTextAreaElement
            ? el.value
            : (el.getAttribute('aria-checked') ??
                  el.getAttribute('aria-pressed') ??
                  el.textContent ??
                  '');
    });
}

/** Có nội dung chưa lưu: còn ô để nhập và giá trị khác lúc đầu */
export function draftChanged(root: Element, start: string[]): boolean {
    const now = draftOf(root);

    return now.length > 0 && now.join('\n') !== start.join('\n');
}

/** Gọi khi một lệnh ghi vừa thành công. Trang tự tải lại số liệu (GET) không tính: lúc đó người dùng vẫn đang nhập dở. */
export function onSaved(done: () => void): () => void {
    let writing = false;
    const stops = [
        router.on('start', (event) => {
            writing ||= event.detail.visit.method !== 'get';
        }),
        router.on('success', () => {
            if (writing) {
                done();
            }
        }),
        router.on('finish', (event) => {
            writing &&= event.detail.visit.method === 'get';
        }),
    ];

    return () => stops.forEach((stop) => stop());
}
