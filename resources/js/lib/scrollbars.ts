/** Cuộn xong bao lâu thì thanh cuộn ẩn đi */
const LINGER = 900;

/** Chuột cách mép phải màn hình chừng này thì hiện thanh cuộn của trang */
const NEAR = 32;

/**
 * Thanh cuộn bình thường ẩn (người dùng yêu cầu 26-12-2026). Khung cuộn bên trong hiện khi rê chuột vào, CSS tự lo
 * (`components.css`, mục Thanh cuộn). Ở đây lo hai việc CSS không biết: khung nào đang cuộn (bàn phím, cảm ứng, lăn chuột)
 * và chuột có đang gần thanh cuộn của cả trang không.
 */
export function installScrollbars() {
    const html = document.documentElement;
    const timers = new WeakMap<Element, number>();

    html.dataset.scrollbar = 'auto';

    document.addEventListener(
        'scroll',
        (e) => {
            const el = e.target instanceof Element ? e.target : html;

            el.setAttribute('data-scrolling', '');
            window.clearTimeout(timers.get(el));
            timers.set(
                el,
                window.setTimeout(
                    () => el.removeAttribute('data-scrolling'),
                    LINGER,
                ),
            );
        },
        { capture: true, passive: true },
    );
    document.addEventListener(
        'pointermove',
        (e) =>
            html.toggleAttribute(
                'data-scroll-near',
                e.pointerType === 'mouse' &&
                    e.clientX >= window.innerWidth - NEAR,
            ),
        { passive: true },
    );
    html.addEventListener('pointerleave', () =>
        html.removeAttribute('data-scroll-near'),
    );
}
