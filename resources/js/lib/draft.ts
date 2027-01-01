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

/** Nơi vừa gửi lệnh ghi: form được gửi, hoặc hộp thoại không có form mà nút trong đó vừa được bấm */
export type Sent = { form: Element | null; box: Element | null };

/** Theo dõi người dùng đang gửi từ đâu, để lưu một form không coi luôn các form khác đang mở là đã lưu */
export function createSender() {
    let form: Element | null = null;
    let box: Element | null = null;

    return {
        submit: (target: Element | null) => {
            form = target;
        },
        /** Vừa bấm chuột, gõ phím ở đây */
        touch: (target: Element) => {
            box = target.closest('[data-slot=dialog-content]');

            // hộp hỏi lại hiện ra giữa lúc gửi thì vẫn là form đó đang gửi
            if (!form?.contains(target) && !box?.matches('[data-no-guard]')) {
                form = null;
            }
        },
        now: (): Sent => ({ form, box }),
        /** Gửi xong: lệnh sau không có sự kiện submit thì không phải của form này nữa */
        done: (sent: Sent) => {
            if (form === sent.form) {
                form = null;
            }
        },
    };
}

/** Khung này (form của trang, hộp thoại) có phải nơi vừa gửi không. Hộp có form thì phải chính form đó được gửi. */
export function sentFrom({ form, box }: Sent, root: Element): boolean {
    return form
        ? root.contains(form)
        : box === root && !root.querySelector('form');
}

/** Giá trị lúc đầu của các form trên trang, ghi lại ngay trước lần chạm đầu tiên */
export function createDrafts() {
    const starts = new Map<HTMLFormElement, string[]>();

    return {
        touch: (form: HTMLFormElement) => {
            if (!starts.has(form)) {
                starts.set(form, draftOf(form));
            }
        },
        /** Form đầu tiên có nội dung chưa lưu */
        dirty: (): HTMLFormElement | null => {
            for (const [form, start] of starts) {
                if (!form.isConnected) {
                    starts.delete(form);
                } else if (draftChanged(form, start)) {
                    return form;
                }
            }

            return null;
        },
        /** Trang sắp vẽ lại theo dữ liệu mới: form chưa ai sửa thì lấy mốc theo dữ liệu mới, form đang sửa dở giữ mốc cũ */
        refresh: () => {
            for (const [form, start] of starts) {
                if (!form.isConnected || !draftChanged(form, start)) {
                    starts.delete(form);
                }
            }
        },
        /** Chỉ form vừa gửi là đã lưu */
        saved: (sent: Sent) => {
            for (const form of starts.keys()) {
                if (sentFrom(sent, form)) {
                    starts.delete(form);
                }
            }
        },
        clear: () => starts.clear(),
    };
}

const sender = createSender();
let watching = false;

/** Form lưu bằng nút nằm ngoài nó, không phát sự kiện submit: gọi ngay trước khi gửi */
export const markSubmitted = (form: Element | null): void =>
    sender.submit(form);

function watchSender(): void {
    if (watching) {
        return;
    }

    watching = true;
    const touch = (e: Event) =>
        e.target instanceof Element && sender.touch(e.target);
    document.addEventListener('pointerdown', touch, true);
    document.addEventListener('keydown', touch, true);
    document.addEventListener(
        'submit',
        (e) => sender.submit(e.target as Element),
        true,
    );
}

/**
 * Gọi khi một lệnh ghi vừa thành công, kèm nơi đã gửi nó. Trang tự tải lại số liệu (GET) không tính: lúc đó người dùng vẫn
 * đang nhập dở.
 */
export function onSaved(done: (sent: Sent) => void): () => void {
    let writing: { id: string; sent: Sent } | null = null;
    watchSender();
    const stops = [
        router.on('start', ({ detail: { visit } }) => {
            if (visit.method !== 'get') {
                writing = { id: visit.id, sent: sender.now() };
            }
        }),
        router.on('success', (event) => {
            if (writing && event.detail.visitId === writing.id) {
                done(writing.sent);
                sender.done(writing.sent);
            }
        }),
        router.on('finish', ({ detail: { visit } }) => {
            if (visit.id === writing?.id) {
                writing = null;
            }
        }),
    ];

    return () => stops.forEach((stop) => stop());
}
