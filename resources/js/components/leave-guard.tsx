import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import { onBack } from '@/lib/back-guard';
import { draftChanged, draftOf, onSaved } from '@/lib/draft';
import { useT } from '@/lib/i18n';

/** Bấm nút Huỷ của chính form là đã muốn bỏ, không hỏi nữa */
const OWN_CLICK = 400;

/** Nơi muốn tới: một trang, hoặc lùi / tiến trong lịch sử trình duyệt */
type Leave = { to: URL } | { go: number };

/** Vị trí trong lịch sử của trình duyệt, để biết đang bấm lùi hay tiến. Trình duyệt cũ không cho biết thì coi là lùi. */
const historyIndex = () =>
    (window as { navigation?: { currentEntry?: { index: number } | null } })
        .navigation?.currentEntry?.index ?? null;

/**
 * Form của trang đang nhập dở mà sang trang khác hoặc đóng thẻ thì hỏi lại. Đặt một lần ở layout. Nút Back / Forward của
 * trình duyệt và F5 thì hỏi cả khi đang nhập dở trong hộp thoại (hộp thoại trả lời qua sự kiện tm:has-draft).
 * Form không cần giữ (bộ lọc) thì thêm data-no-guard.
 */
export default function LeaveGuard() {
    const t = useT();
    const [leave, setLeave] = useState<Leave | null>(null);
    const passing = useRef(false);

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
        // chỗ đang đứng: tới lúc trình duyệt báo Back thì địa chỉ đã đổi rồi
        let here = { path: location.pathname, index: historyIndex() };
        const stay = () => {
            here = { path: location.pathname, index: historyIndex() };
        };
        // ghi lại giá trị ban đầu ngay trước lần chạm đầu tiên vào form
        const touch = (e: Event) => {
            stay();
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
                    setLeave({ to: visit.url });
                }
            }),
            router.on('navigate', stay),
            // đã lưu: những gì đang hiện là mốc mới
            onSaved(() => starts.clear()),
        ];
        const hasDraft = () =>
            !!dirty() ||
            !window.dispatchEvent(
                new Event('tm:has-draft', { cancelable: true }),
            );
        const warn = (e: BeforeUnloadEvent) => {
            if (hasDraft()) {
                e.preventDefault();
            }
        };
        // Back / Forward không huỷ được: trả trình duyệt về chỗ cũ trước khi Inertia kịp đổi trang, rồi mới hỏi
        let restoring = false;
        const back = (e: PopStateEvent) => {
            if (restoring) {
                restoring = false;
                e.stopImmediatePropagation();

                return;
            }

            if (passing.current) {
                passing.current = false;

                return;
            }

            if (location.pathname === here.path || !hasDraft()) {
                return;
            }

            e.stopImmediatePropagation();
            const index = historyIndex();
            const go =
                index === null || here.index === null
                    ? -1
                    : index - here.index || -1;
            restoring = true;
            history.go(-go);
            setLeave({ go });
        };
        const discard = () => starts.clear();
        window.addEventListener('beforeunload', warn);
        stops.push(onBack(back));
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
        leave && (
            <ConfirmDialog
                title={t('common.discard_title')}
                description={t('common.discard_text')}
                confirm={t('common.discard')}
                cancel={t('common.keep_editing')}
                onClose={() => setLeave(null)}
                onConfirm={() => {
                    window.dispatchEvent(new Event('tm:discard-draft'));
                    setLeave(null);

                    if ('to' in leave) {
                        router.visit(leave.to);
                    } else {
                        passing.current = true;
                        history.go(leave.go);
                    }
                }}
            />
        )
    );
}
