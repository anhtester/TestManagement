import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import InputError from '@/components/input-error';
import { fieldProblem } from '@/lib/field-check';
import type { Problem } from '@/lib/field-check';
import { useT } from '@/lib/i18n';

type Control = HTMLInputElement | HTMLTextAreaElement;
type Shown = { control: Control; host: HTMLElement; problem: Problem };

const CONTROLS =
    'input:not([type=checkbox], [type=radio], [type=file], [type=hidden]), textarea';
/** Ngừng gõ chừng này mới báo, để không nháy đỏ theo từng phím */
const PAUSE = 500;

/** Lỗi server đang hiện của một .field */
const SERVER = ':scope > .error-text';

/** Từ lúc này lớp này giữ trạng thái của ô: ẩn lỗi server, nhớ viền đỏ React đã đặt để trả lại khi gửi */
function takeOver(field: Element, el: Control): void {
    if (!field.hasAttribute('data-live')) {
        field.setAttribute(
            'data-live',
            field.querySelector(SERVER) && el.ariaInvalid ? 'invalid' : '',
        );
    }
}

let hosts = 0;

/** Ô chính của một .field trong form; ô phụ (độ dài mật khẩu cần tạo) và ô ngoài form thì bỏ qua */
function controlOf(target: EventTarget | null): Control | null {
    const el = target as Control | null;

    return el?.form?.noValidate &&
        el.closest('.field')?.querySelector(CONTROLS) === el
        ? el
        : null;
}

/** Ô "nhập lại" của ô này, hoặc ô gốc của ô nhập lại */
function partner(el: Control, repeat: boolean): Control | null {
    const name = repeat
        ? `${el.name}_confirmation`
        : el.name.replace(/_confirmation$/, '');
    const found =
        el.name && name !== el.name ? el.form?.elements.namedItem(name) : null;

    return found instanceof HTMLInputElement ? found : null;
}

function problemOf(el: Control, typing = false): Problem | null {
    if (el.disabled || el.readOnly) {
        return null;
    }

    return fieldProblem(
        el.value,
        {
            required: el.required,
            type: el.type,
            password: el.getAttribute('passwordrules'),
            range: el.dataset.range,
            same: partner(el, false)?.value,
        },
        typing,
    );
}

/** Chỗ vẽ dòng lỗi: ngay dưới ô, sau dòng trợ giúp nếu có. Nằm lại trong .field để dùng lần sau, lúc trống không chiếm chỗ */
function hostOf(el: Control): HTMLElement {
    const field = el.closest('.field')!;
    const old = field.querySelector<HTMLElement>(':scope > [data-live-error]');

    if (old) {
        return old;
    }

    let after: Element = el;

    while (after.parentElement !== field) {
        after = after.parentElement!;
    }

    if (after.nextElementSibling?.classList.contains('help')) {
        after = after.nextElementSibling;
    }

    const host = document.createElement('div');
    host.className = 'contents';
    host.setAttribute('data-live-error', String(++hosts));
    after.after(host);

    return host;
}

/**
 * Báo lỗi ngay lúc nhập cho mọi form (người dùng yêu cầu 25-12-2026: không đợi bấm nút mới báo). Đặt một lần ở layout, đọc
 * required, type, passwordrules, data-range ngay trên ô nên form mới không phải làm gì thêm. Ngừng gõ hoặc rời ô thì báo;
 * sửa đúng thì mất ngay; bấm gửi khi còn ô sai thì báo hết và đưa con trỏ về ô sai đầu tiên. Lỗi server trả về của ô đang
 * sửa được ẩn đi (data-live, xem app.css) vì nó nói về giá trị cũ.
 */
export default function LiveValidation() {
    const t = useT();
    const [shown, setShown] = useState<Shown[]>([]);

    useEffect(() => {
        const timers = new Map<Control, number>();
        const wrong = new Set<Control>();
        // ô vừa gửi xong: form tự xoá trắng để nhập tiếp, đừng đòi điền khi người dùng chưa gõ gì
        const sent = new WeakSet<Control>();
        let pointerDown = false;

        const stop = (el: Control) => {
            window.clearTimeout(timers.get(el));
            timers.delete(el);
        };
        const show = (el: Control, problem: Problem | null) => {
            if (!el.isConnected) {
                problem = null;
            }

            if (problem) {
                const host = hostOf(el);
                wrong.add(el);
                takeOver(el.closest('.field')!, el);
                el.setAttribute('aria-invalid', 'true');
                setShown((all) => [
                    ...all.filter((s) => s.control !== el),
                    { control: el, host, problem },
                ]);
            } else if (wrong.delete(el)) {
                el.removeAttribute('aria-invalid');
                setShown((all) => all.filter((s) => s.control !== el));
            }
        };
        const check = (el: Control, typing = false) => {
            stop(el);
            show(el, problemOf(el, typing));
        };
        /** Trả ô về cho lỗi của server: sắp gửi, hoặc trang vừa gửi */
        const release = (form?: HTMLFormElement) => {
            for (const el of [...timers.keys(), ...wrong]) {
                if (!form || el.form === form) {
                    stop(el);
                    show(el, null);
                }
            }

            (form ?? document)
                .querySelectorAll('.field[data-live]')
                .forEach((field) => {
                    const invalid = field.getAttribute('data-live');
                    field.removeAttribute('data-live');

                    if (invalid && field.querySelector(SERVER)) {
                        field
                            .querySelector(CONTROLS)
                            ?.setAttribute('aria-invalid', 'true');
                    }
                });
        };

        const onInput = (e: Event) => {
            const el = controlOf(e.target);

            if (!el) {
                return;
            }

            const field = el.closest('.field')!;
            sent.delete(el);

            // lỗi server đang hiện là của giá trị cũ
            if (
                !field.hasAttribute('data-live') &&
                field.querySelector(SERVER)
            ) {
                takeOver(field, el);
                el.removeAttribute('aria-invalid');
            }

            for (const one of [el, partner(el, true)]) {
                if (!one || (one !== el && one.value === '')) {
                    continue;
                }

                stop(one);

                // đang đỏ: cập nhật theo từng phím để sửa đúng là hết ngay
                if (wrong.has(one)) {
                    check(one, one === el);
                } else {
                    timers.set(
                        one,
                        window.setTimeout(() => check(one, one === el), PAUSE),
                    );
                }
            }
        };
        const onLeave = (e: FocusEvent) => {
            const el = controlOf(e.target);

            // chuyển sang cửa sổ khác không phải là rời ô
            if (!el || !document.hasFocus()) {
                return;
            }

            // lỗi server còn nguyên và ô chưa sửa gì thì để nguyên
            const field = el.closest('.field')!;
            const run = () => {
                if (
                    el.isConnected &&
                    document.activeElement !== el &&
                    !el.closest('[data-state=closed]') &&
                    !(sent.has(el) && el.value === '') &&
                    (field.hasAttribute('data-live') ||
                        !field.querySelector(SERVER))
                ) {
                    check(el);
                }
            };

            // rời ô vì bấm chuột: đợi bấm xong, dòng lỗi hiện ra không đẩy nút đi khỏi con trỏ
            if (pointerDown) {
                window.addEventListener(
                    'pointerup',
                    () => window.setTimeout(run, 50),
                    { once: true },
                );
            } else {
                run();
            }
        };
        const onDown = () => (pointerDown = true);
        const onUp = () => (pointerDown = false);
        // nút điền hộ (tạo mật khẩu, đóng hộp thoại) không phát sự kiện nhập
        const onClick = () =>
            window.setTimeout(() => [...wrong].forEach((el) => check(el)));
        const onSubmit = (e: SubmitEvent) => {
            const form = e.target as HTMLFormElement;

            if (!form.noValidate) {
                return;
            }

            const bad = [...form.elements]
                .map(controlOf)
                .filter((el) => el?.checkVisibility() && problemOf(el));

            if (bad.length === 0) {
                release(form);
                [...form.elements].forEach((el) => {
                    const control = controlOf(el);

                    if (control) {
                        sent.add(control);
                    }
                });

                return;
            }

            e.preventDefault();
            e.stopPropagation();
            bad.forEach((el) => check(el!));
            bad[0]!.focus();
        };

        document.addEventListener('input', onInput);
        document.addEventListener('focusout', onLeave);
        document.addEventListener('pointerdown', onDown, true);
        window.addEventListener('pointerup', onUp, true);
        window.addEventListener('pointercancel', onUp, true);
        document.addEventListener('click', onClick);
        document.addEventListener('submit', onSubmit, true);
        const offStart = router.on('start', (e) => {
            if (e.detail.visit.method !== 'get') {
                release();
            }
        });

        // gõ tiếp trong lúc đợi: lỗi vừa về vẫn phải thấy được
        const offError = router.on('error', () => release());

        return () => {
            release();
            document.removeEventListener('input', onInput);
            document.removeEventListener('focusout', onLeave);
            document.removeEventListener('pointerdown', onDown, true);
            window.removeEventListener('pointerup', onUp, true);
            window.removeEventListener('pointercancel', onUp, true);
            document.removeEventListener('click', onClick);
            document.removeEventListener('submit', onSubmit, true);
            offStart();
            offError();
        };
    }, []);

    return shown.map(({ host, problem }) =>
        createPortal(
            <InputError
                message={t(problem.key, {
                    ...problem.params,
                    ...(problem.missing && {
                        kinds: problem.missing.map((k) => t(k)).join(', '),
                    }),
                })}
            />,
            host,
            host.dataset.liveError,
        ),
    );
}
