import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import { draftChanged, draftOf, onSaved } from '@/lib/draft';
import { useT } from '@/lib/i18n';

/** Bấm nút Huỷ của chính form là đã muốn bỏ, không hỏi nữa */
const OWN_CLICK = 400;

/**
 * Form của trang (không phải hộp thoại) đang nhập dở mà sang trang khác hoặc đóng thẻ thì hỏi lại. Đặt một lần ở layout.
 * Form không cần giữ (bộ lọc) thì thêm data-no-guard.
 */
export default function LeaveGuard() {
    const t = useT();
    const [leaveTo, setLeaveTo] = useState<URL | null>(null);

    useEffect(() => {
        const starts = new Map<HTMLFormElement, string[]>();
        let clicked: { form: Element | null; at: number } | null = null;
        const formOf = (target: EventTarget | null) => {
            const form = (target as Element | null)?.closest?.('form');

            return form?.closest('main') &&
                !form.closest('[role=dialog], [data-no-guard]')
                ? form
                : null;
        };
        // ghi lại giá trị ban đầu ngay trước lần chạm đầu tiên vào form
        const touch = (e: Event) => {
            const form = formOf(e.target);

            if (form && !starts.has(form)) {
                starts.set(form, draftOf(form));
            }

            if (e.type === 'pointerdown') {
                clicked = { form, at: Date.now() };
            }
        };
        const dirty = () => {
            for (const [form, start] of starts) {
                if (!form.isConnected) {
                    starts.delete(form);
                } else if (draftChanged(form, start)) {
                    return form;
                }
            }

            return null;
        };
        const events = ['pointerdown', 'keydown', 'focusin'] as const;
        events.forEach((name) => document.addEventListener(name, touch, true));
        const stops = [
            router.on('before', (event) => {
                const { visit } = event.detail;

                if (
                    visit.method !== 'get' ||
                    visit.prefetch ||
                    // lọc, sắp xếp trên cùng trang thì form còn nguyên; tải lại cả trang (bấm logo) thì mất
                    (visit.url.pathname === location.pathname && !visit.fresh)
                ) {
                    return;
                }

                const form = dirty();

                if (
                    form &&
                    !(
                        clicked?.form === form &&
                        Date.now() - clicked.at < OWN_CLICK
                    )
                ) {
                    event.preventDefault();
                    setLeaveTo(visit.url);
                }
            }),
            // đã lưu: những gì đang hiện là mốc mới
            onSaved(() => starts.clear()),
        ];
        const warn = (e: BeforeUnloadEvent) => {
            if (dirty()) {
                e.preventDefault();
            }
        };
        const discard = () => starts.clear();
        window.addEventListener('beforeunload', warn);
        window.addEventListener('tm:discard-draft', discard);

        return () => {
            events.forEach((name) =>
                document.removeEventListener(name, touch, true),
            );
            stops.forEach((stop) => stop());
            window.removeEventListener('beforeunload', warn);
            window.removeEventListener('tm:discard-draft', discard);
        };
    }, []);

    return (
        leaveTo && (
            <ConfirmDialog
                title={t('common.discard_title')}
                description={t('common.discard_text')}
                confirm={t('common.discard')}
                cancel={t('common.keep_editing')}
                onClose={() => setLeaveTo(null)}
                onConfirm={() => {
                    window.dispatchEvent(new Event('tm:discard-draft'));
                    setLeaveTo(null);
                    router.visit(leaveTo);
                }}
            />
        )
    );
}
