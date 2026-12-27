import { usePage } from '@inertiajs/react';
import { ChevronRight, CircleX, Info } from 'lucide-react';
import {
    createContext,
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';
import { createPortal, flushSync } from 'react-dom';
import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';
import type { TourKey, TourStep } from '@/lib/tours';

/**
 * Tour hướng dẫn từng bước, cùng kiểu atTour của AnhTester LMS (.claude/plans/23-onboarding-tour.md của repo LMS; người
 * dùng gửi ảnh mẫu 22-12-2026): phủ tối khoét lỗ quanh phần tử, hộp gợi ý có nhãn nhỏ, nút ⓧ, mũi nhọn chỉ vào phần tử,
 * chấm tiến độ và nút Tiếp nhỏ gọn. Khung luôn khoanh trọn phần tử: thử đặt hộp dưới / trên / phải / trái, chưa đủ chỗ thì
 * cuộn phần tử lên sát thanh trên cùng rồi thử lại. Phần tử cao hơn cả màn hình mới khoanh phần đầu, và chỉ dừng ở chỗ
 * trống giữa hai hàng, không cắt ngang thẻ hay dòng chữ (người dùng báo 25-12-2026: khung cắt ngang hàng thẻ thứ hai).
 * Bước không có phần tử tự bỏ qua; el là mảng thì khoanh hợp các khung.
 * Chuyển bước: tính sẵn chỗ cuộn, khung và hộp một lần rồi cho cả ba trượt cùng nhịp; không đặt lại theo từng nấc cuộn (người
 * dùng báo 26-12-2026: hộp nhảy trên xuống dưới, khung rung trong lúc trang đang cuộn).
 * Esc đóng, ← / → lui tới. Đã xem lưu theo tài khoản (POST /onboarding) ngay khi tour hiện.
 */

type Box = { top: number; left: number; width: number; height: number };
type Pop = { top: number; left: number; side: string; arrow: number };
/** done = false: chưa khoanh được trọn phần tử hoặc hộp phải đè lên nó */
type Place = { box: Box | null; pop: Pop; done: boolean };

const PAD = 6;
const GAP = 14;
const EDGE = 12;
const RADIUS = 12;
/** Phần đầu tối thiểu còn khoanh khi phần tử quá cao */
const MIN_HEAD = 20;
/** Thời gian trượt sang bước khác */
const GLIDE_MS = 320;
/** Người dùng ngừng cuộn bấy lâu thì hộp mới chọn lại chỗ đứng */
const QUIET_MS = 140;

function shown(el: Element): boolean {
    const r = el.getBoundingClientRect();

    return (
        r.width > 0 &&
        r.height > 0 &&
        getComputedStyle(el).visibility !== 'hidden'
    );
}

/** Phần tử của một bước: [] = bước giữa màn hình, null = không có trên trang này → bỏ qua */
function targets(step: TourStep): Element[] | null {
    if (!step.el) {
        return [];
    }

    const pick = (selectors: string[]) =>
        selectors.flatMap((s) =>
            [...document.querySelectorAll(s)].filter(shown).slice(0, 1),
        );
    const found = pick(Array.isArray(step.el) ? step.el : [step.el]);

    if (found.length) {
        return found;
    }

    const alt = step.alt ? pick([step.alt]) : [];

    return alt.length ? alt : null;
}

type Edges = { top: number; left: number; bottom: number; right: number };

const hull = (rects: Edges[]): Edges => ({
    top: Math.min(...rects.map((r) => r.top)),
    left: Math.min(...rects.map((r) => r.left)),
    bottom: Math.max(...rects.map((r) => r.bottom)),
    right: Math.max(...rects.map((r) => r.right)),
});

/** Khung thật của phần tử, kể cả phần đang nằm ngoài màn hình */
const measure = (els: Element[]): Edges =>
    hull(els.map((e) => e.getBoundingClientRect()));

/** Phần tử nằm trong khối đứng yên khi trang cuộn (thanh trên cùng, cột menu) */
function pinned(el: Element): boolean {
    for (let p: Element | null = el; p; p = p.parentElement) {
        if (['fixed', 'sticky'].includes(getComputedStyle(p).position)) {
            return true;
        }
    }

    return false;
}

/** Phần đang nhìn thấy: bỏ phần bị khung cuộn riêng, thanh trên cùng hay mép màn hình che. null = không thấy gì */
function visible(els: Element[]): Edges | null {
    const parts = els.flatMap((el) => {
        const r = el.getBoundingClientRect();
        let top = Math.max(r.top, pinned(el) ? 0 : topInset());
        let left = Math.max(r.left, 0);
        let bottom = Math.min(r.bottom, window.innerHeight);
        let right = Math.min(r.right, window.innerWidth);

        for (
            let p = el.parentElement, from: Element = el;
            p && p !== document.body;
            from = p, p = p.parentElement
        ) {
            // khối fixed không bị khung cha cắt
            if (getComputedStyle(from).position === 'fixed') {
                break;
            }

            if (getComputedStyle(p).overflowY !== 'visible') {
                const c = p.getBoundingClientRect();
                top = Math.max(top, c.top);
                left = Math.max(left, c.left);
                bottom = Math.min(bottom, c.bottom);
                right = Math.min(right, c.right);
            }
        }

        return bottom - top > 4 && right - left > 4
            ? [{ top, left, bottom, right }]
            : [];
    });

    return parts.length ? hull(parts) : null;
}

/** Thêm lề quanh phần tử; khung sát mép màn hình thì giữ trong màn hình để viền không bị lẹm */
function pad(e: Edges): Box {
    const top = Math.max(2, e.top - PAD);
    const left = Math.max(2, e.left - PAD);

    return {
        top,
        left,
        width: Math.min(window.innerWidth - 2, e.right + PAD) - left,
        height: Math.min(window.innerHeight - 2, e.bottom + PAD) - top,
    };
}

/** Thứ mà khung cắt ngang qua là thấy ngay: chữ, hình, khối có nền hoặc viền */
function solid(el: Element): boolean {
    if (el.matches('svg, img, canvas, video, input, button')) {
        return true;
    }

    if (
        [...el.childNodes].some(
            (n) => n.nodeType === Node.TEXT_NODE && n.textContent?.trim(),
        )
    ) {
        return true;
    }

    const s = getComputedStyle(el);

    return (
        parseFloat(s.borderBottomWidth) > 0 ||
        !/^(transparent|rgba\(.*, 0\))$/.test(s.backgroundColor)
    );
}

/** Khe trống thấp nhất ở trên limit, nơi khung dừng mà không cắt ngang thẻ hay dòng chữ nào. null = không có khe nào */
function rowEnd(els: Element[], limit: number): number | null {
    const { top } = measure(els);
    const rects = els
        .flatMap((el) => [...el.querySelectorAll('*')])
        .filter((el) => !el.parentElement?.closest('svg') && solid(el))
        .slice(0, 800)
        .map((el) => el.getBoundingClientRect())
        .filter((r) => r.height > 0);
    const ends = [...new Set(rects.map((r) => Math.round(r.bottom)))]
        .filter((y) => y <= limit && y - top >= MIN_HEAD)
        .sort((a, b) => b - a);

    return (
        ends.find(
            (y) => !rects.some((r) => r.top < y - 1 && r.bottom > y + 1),
        ) ?? null
    );
}

/** Lỗ bo góc trên lớp phủ: cả màn hình trừ khung phần tử (evenodd). Không dùng box-shadow 200vmax: Chrome không vẽ */
function hole(b: Box): string {
    const w = window.innerWidth;
    const h = window.innerHeight;
    const r = Math.min(RADIUS, b.width / 2, b.height / 2);
    const { top: y, left: x } = b;
    const x2 = x + b.width;
    const y2 = y + b.height;

    return `path(evenodd, 'M0 0H${w}V${h}H0Z M${x + r} ${y}H${x2 - r}A${r} ${r} 0 0 1 ${x2} ${y + r}V${y2 - r}A${r} ${r} 0 0 1 ${x2 - r} ${y2}H${x + r}A${r} ${r} 0 0 1 ${x} ${y2 - r}V${y + r}A${r} ${r} 0 0 1 ${x + r} ${y}Z')`;
}

/** Phần trên của trang bị thanh trên cùng (dính) che */
function topInset(): number {
    return (
        document.querySelector('.topbar')?.getBoundingClientRect().bottom ?? 0
    );
}

/** Các khung cuộn chứa phần tử (cột menu, cả trang), kèm chỗ đang cuộn tới */
function scrollers(
    els: Element[],
): { el: Element; top: number; left: number }[] {
    const found = new Set<Element>();

    for (const el of els) {
        for (let p = el.parentElement; p; p = p.parentElement) {
            if (/(auto|scroll)/.test(getComputedStyle(p).overflowY)) {
                found.add(p);
            }
        }
    }

    found.add(document.scrollingElement ?? document.documentElement);

    return [...found].map((el) => ({
        el,
        top: el.scrollTop,
        left: el.scrollLeft,
    }));
}

/**
 * Cuộn thẳng phần tử vào màn hình: vừa thì để giữa, cao quá nửa màn hình thì đưa mép trên xuống sát thanh trên cùng. Chạy
 * trọn trong một khung hình để đo điểm đến, phần trượt do glide() lo.
 */
function reveal(els: Element[], forceTop = false): void {
    const box = measure(els);
    const seen = visible(els);
    const whole =
        seen !== null && seen.top - box.top < 1 && box.bottom - seen.bottom < 1;
    const tall = box.bottom - box.top > window.innerHeight * 0.5;

    if (whole && els.every(pinned)) {
        return; // thanh trên cùng, cột menu: đang thấy đủ thì cuộn trang cũng không đổi gì
    }

    if (forceTop || tall) {
        const start = topInset() + EDGE + PAD;

        if (Math.abs(box.top - start) > 4) {
            // phần tử nằm trong khung cuộn riêng (cột menu) thì để trình duyệt tự cuộn khung đó
            const html = els[0] as HTMLElement;
            const margin = html.style.scrollMarginTop;
            html.style.scrollMarginTop = `${start}px`;
            html.scrollIntoView({ block: 'start', behavior: 'instant' });
            html.style.scrollMarginTop = margin;
        }
    } else if (
        !whole ||
        (!els.every(pinned) && box.top < topInset() + EDGE) ||
        box.bottom > window.innerHeight - EDGE
    ) {
        els[0].scrollIntoView({ block: 'center', behavior: 'instant' });
    }
}

/** Dời khung theo phần tử đang cuộn; phần chui dưới thanh trên cùng hay ra ngoài màn hình thì bỏ */
function shift(box: Box, x: number, y: number, inset: number): Box | null {
    const top = Math.max(inset, box.top + y);
    const bottom = Math.min(window.innerHeight - 2, box.top + y + box.height);

    return bottom - top > 4
        ? { top, left: box.left + x, width: box.width, height: bottom - top }
        : null;
}

/** Ghi "đã xem" (tour hiện là tính đã xem: lưu giữa chừng tải lại trang không bật lại) */
function markSeen(key: TourKey): void {
    const token = decodeURIComponent(
        document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
    );
    void fetch('/onboarding', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ action: 'seen', key }),
    }).catch(() => {});
}

/** Đã chạy trong lần mở trang này (props auth.user chỉ cập nhật ở lần tải sau) */
const started = new Set<TourKey>();

function Overlay({ steps, onEnd }: { steps: TourStep[]; onEnd: () => void }) {
    const t = useT();
    const [index, setIndex] = useState(0);
    const [box, setBox] = useState<Box | null>(null);
    const [pop, setPop] = useState<Pop | null>(null);
    const popRef = useRef<HTMLDivElement>(null);
    const nextRef = useRef<HTMLButtonElement>(null);
    const step = steps[index];
    const last = index === steps.length - 1;

    /** Thứ đang hiện, để bước sau trượt tiếp từ đúng chỗ đó; at là khung phần tử lúc đặt */
    const now = useRef<{ box: Box | null; pop: Pop | null; at: Edges | null }>({
        box: null,
        pop: null,
        at: null,
    });
    /** Dừng lần trượt đang chạy; null = không trượt */
    const stop = useRef<(() => void) | null>(null);

    const show = useCallback((nextBox: Box | null, nextPop: Pop) => {
        now.current.box = nextBox;
        now.current.pop = nextPop;
        setBox(nextBox);
        setPop(nextPop);
    }, []);

    /** Chỗ đứng của khung và hộp theo vị trí cuộn hiện tại */
    const compute = useCallback((): Place | null => {
        const els = targets(step);
        const el = popRef.current;

        if (!el) {
            return null;
        }

        const w = el.offsetWidth;
        const h = el.offsetHeight;
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const middle = Math.max(EDGE, (vw - w) / 2);
        const put = (box: Box | null, pop: Pop, done: boolean): Place => ({
            box,
            pop,
            done,
        });

        if (!els || !els.length) {
            return put(
                null,
                {
                    top: Math.max(EDGE, (vh - h) / 2),
                    left: middle,
                    side: 'center',
                    arrow: 0,
                },
                true,
            );
        }

        const float: Pop = {
            top: Math.max(EDGE, vh - h - EDGE),
            left: middle,
            side: 'float',
            arrow: 0,
        };
        const real = measure(els);
        const seen = visible(els);

        if (!seen) {
            return put(null, float, false); // người dùng cuộn phần tử ra khỏi màn hình
        }

        const whole =
            seen.top - real.top < 1 &&
            real.bottom - seen.bottom < 1 &&
            seen.bottom <= vh - 2;
        const target = pad(seen);
        const bottom = target.top + target.height;
        const right = target.left + target.width;
        const center = target.left + target.width / 2;
        const left = Math.max(EDGE, Math.min(center - w / 2, vw - w - EDGE));
        const arrow = Math.min(Math.max(20, center - left), w - 20);
        const above = target.top - GAP - h;
        const below = (top: number): Pop => ({
            top,
            left,
            side: 'bottom',
            arrow,
        });

        if (bottom + GAP + h <= vh - EDGE) {
            return put(target, below(bottom + GAP), whole);
        }

        if (whole && above >= topInset() + EDGE) {
            return put(target, { top: above, left, side: 'top', arrow }, true);
        }

        /** Khoanh tới chỗ dừng y; không có chỗ dừng đẹp thì khoanh hết phần đang thấy */
        const until = (y: number | null): Box =>
            y === null ? target : { ...target, height: y + PAD - target.top };
        const side =
            right + GAP + w <= vw - EDGE
                ? { side: 'right', left: right + GAP }
                : target.left - GAP - w >= EDGE
                  ? { side: 'left', left: target.left - GAP - w }
                  : null;

        if (side) {
            const top = Math.max(
                EDGE,
                Math.min(
                    Math.max(topInset() + EDGE, target.top),
                    vh - h - EDGE,
                ),
            );

            return put(
                whole
                    ? target
                    : until(rowEnd(els, Math.min(seen.bottom, vh - EDGE))),
                {
                    ...side,
                    top,
                    arrow: Math.min(
                        Math.max(20, target.top + 24 - top),
                        h - 20,
                    ),
                },
                whole,
            );
        }

        // phần tử và hộp không cùng vừa màn hình: khoanh các hàng đầu, hộp ngay bên dưới
        const cut = rowEnd(els, vh - EDGE - h - GAP - PAD);

        if (cut !== null) {
            return put(until(cut), below(cut + PAD + GAP), false);
        }

        return put(target, float, false);
    }, [step]);

    /**
     * Đi tới chỗ của bước này. Cuộn thẳng tới đích, đo khung và hộp ở đó, trả trang về chỗ cũ (tất cả trước khi trình duyệt
     * vẽ), rồi trượt trang, khung và hộp cùng một nhịp.
     */
    const go = useCallback(
        (then?: () => void) => {
            stop.current?.();

            const els = targets(step) ?? [];
            const from = scrollers(els);

            if (els.length) {
                reveal(els);
            }

            let goal = compute();

            if (goal && !goal.done && els.length) {
                reveal(els, true);
                goal = compute();
            }

            if (!goal) {
                return;
            }

            const moves = from
                .map((f) => ({
                    ...f,
                    toTop: f.el.scrollTop,
                    toLeft: f.el.scrollLeft,
                }))
                .filter((m) => m.toTop !== m.top || m.toLeft !== m.left);
            const at = els.length ? measure(els) : null;
            const target = goal;
            const arrive = () => {
                stop.current = null;
                show(target.box, target.pop);
                now.current.at = at;
                then?.();
            };
            const y = moves.reduce((sum, m) => sum + m.toTop - m.top, 0);
            const x = moves.reduce((sum, m) => sum + m.toLeft - m.left, 0);
            // bước đầu, hoặc bước trước ở giữa màn hình: khung bắt đầu ngay tại phần tử
            const startBox =
                now.current.box ??
                (target.box && {
                    ...target.box,
                    top: target.box.top + y,
                    left: target.box.left + x,
                });
            const startPop = now.current.pop ?? {
                ...target.pop,
                top: target.pop.top + y,
                left: target.pop.left + x,
            };
            const still =
                moves.length === 0 &&
                Math.abs(startPop.top - target.pop.top) < 2 &&
                Math.abs(startPop.left - target.pop.left) < 2;

            if (
                still ||
                matchMedia('(prefers-reduced-motion: reduce)').matches
            ) {
                arrive();

                return;
            }

            moves.forEach((m) => {
                m.el.scrollTop = m.top;
                m.el.scrollLeft = m.left;
            });

            const mix = (a: number, b: number, k: number) => a + (b - a) * k;
            let frame = 0;
            let began = 0;
            const tick = (time: number) => {
                began ||= time;
                const p = Math.min(1, (time - began) / GLIDE_MS);
                const k = p < 0.5 ? 4 * p ** 3 : 1 - (2 - 2 * p) ** 3 / 2;

                moves.forEach((m) => {
                    m.el.scrollTop = mix(m.top, m.toTop, k);
                    m.el.scrollLeft = mix(m.left, m.toLeft, k);
                });

                // vẽ ngay trong khung hình này, nếu không khung đi sau trang một nhịp
                flushSync(() => {
                    if (p === 1) {
                        arrive();

                        return;
                    }

                    const { box: b, pop: q } = target;
                    show(
                        b && startBox
                            ? {
                                  top: mix(startBox.top, b.top, k),
                                  left: mix(startBox.left, b.left, k),
                                  width: mix(startBox.width, b.width, k),
                                  height: mix(startBox.height, b.height, k),
                              }
                            : b,
                        {
                            ...q,
                            top: mix(startPop.top, q.top, k),
                            left: mix(startPop.left, q.left, k),
                        },
                    );
                });

                if (p < 1) {
                    frame = requestAnimationFrame(tick);
                }
            };

            stop.current = () => {
                cancelAnimationFrame(frame);
                stop.current = null;
            };
            frame = requestAnimationFrame(tick);
        },
        [step, compute, show],
    );

    useEffect(() => {
        let timer = 0;

        go(() => nextRef.current?.focus({ preventScroll: true }));

        // đổi cỡ cửa sổ, xoay máy, hoặc phần tử đổi cỡ (tải thêm dữ liệu, thu menu): đặt lại từ đầu, kể cả cuộn
        let width = window.innerWidth;
        let height = window.innerHeight;
        const sizes = new Map<Element, string>();
        const again = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => go(), 150);
        };
        const resized = () => {
            if (window.innerWidth !== width || window.innerHeight !== height) {
                width = window.innerWidth;
                height = window.innerHeight;
                again();
            }
        };
        const observer = new ResizeObserver((entries) => {
            let changed = false;

            for (const { target, contentRect } of entries) {
                const size = `${Math.round(contentRect.width)}x${Math.round(contentRect.height)}`;
                changed ||= sizes.has(target) && sizes.get(target) !== size;
                sizes.set(target, size);
            }

            if (changed) {
                again();
            }
        });
        (targets(step) ?? []).forEach((el) => observer.observe(el));
        window.addEventListener('resize', resized);

        return () => {
            stop.current?.();
            window.clearTimeout(timer);
            observer.disconnect();
            window.removeEventListener('resize', resized);
        };
    }, [step, go]);

    // tour cuộn trang tới từng mục: đóng lại thì trả trang về chỗ người dùng đang đứng lúc mở
    useEffect(() => {
        const page = document.scrollingElement ?? document.documentElement;
        const top = page.scrollTop;
        const path = window.location.pathname;

        return () => {
            if (window.location.pathname === path) {
                page.scrollTo({ top, behavior: 'instant' });
            }
        };
    }, []);

    // người dùng cuộn (cả khung cuộn riêng như cột menu): khung và hộp đi liền theo phần tử, ngừng cuộn mới chọn lại chỗ đứng
    useLayoutEffect(() => {
        let timer = 0;
        const settle = () => {
            const next = compute();
            const els = targets(step) ?? [];

            if (next && !stop.current) {
                show(next.box, next.pop);
                now.current.at = els.length ? measure(els) : null;
            }
        };
        const follow = () => {
            const { box: b, pop: q, at } = now.current;
            const els = targets(step) ?? [];

            if (stop.current || !q || !at || !els.length) {
                return;
            }

            const next = measure(els);
            const x = next.left - at.left;
            const y = next.top - at.top;

            if (Math.abs(x) < 0.5 && Math.abs(y) < 0.5) {
                return;
            }

            const max = window.innerHeight - EDGE;
            const h = popRef.current?.offsetHeight ?? 0;

            flushSync(() => {
                setBox(b && shift(b, x, y, els.every(pinned) ? 0 : topInset()));
                setPop({
                    ...q,
                    left: q.left + x,
                    top: Math.max(EDGE, Math.min(q.top + y, max - h)),
                });
            });
            window.clearTimeout(timer);
            timer = window.setTimeout(settle, QUIET_MS);
        };
        // đang trượt mà người dùng lăn chuột, vuốt: nhường, đặt lại theo chỗ họ dừng
        const yieldTo = () => {
            if (stop.current) {
                stop.current();
                const els = targets(step) ?? [];
                now.current.at = els.length ? measure(els) : null;
                window.clearTimeout(timer);
                timer = window.setTimeout(settle, QUIET_MS);
            }
        };
        window.addEventListener('scroll', follow, true);
        window.addEventListener('wheel', yieldTo, { passive: true });
        window.addEventListener('touchmove', yieldTo, { passive: true });

        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('scroll', follow, true);
            window.removeEventListener('wheel', yieldTo);
            window.removeEventListener('touchmove', yieldTo);
        };
    }, [step, compute, show]);

    useEffect(() => {
        const key = (e: KeyboardEvent) => {
            const typing =
                e.target instanceof HTMLElement &&
                e.target.closest('input, textarea, [contenteditable]');

            if (e.key === 'Escape') {
                onEnd();
            } else if (!typing && e.key === 'ArrowRight') {
                setIndex((i) => Math.min(i + 1, steps.length - 1));
            } else if (!typing && e.key === 'ArrowLeft') {
                setIndex((i) => Math.max(i - 1, 0));
            }
        };
        window.addEventListener('keydown', key);

        return () => window.removeEventListener('keydown', key);
    }, [onEnd, steps.length]);

    const kicker =
        index === 0
            ? 'tour.kicker_start'
            : last
              ? 'tour.kicker_last'
              : 'tour.kicker';

    return createPortal(
        <>
            <div
                className="tour-dim"
                style={box ? { clipPath: hole(box) } : undefined}
                data-test="tour-dim"
            />
            {box && (
                <div
                    className="tour-spot"
                    style={{
                        top: box.top,
                        left: box.left,
                        width: box.width,
                        height: box.height,
                    }}
                    data-test="tour-spot"
                />
            )}
            <div
                ref={popRef}
                className="tour-pop"
                role="dialog"
                aria-modal="false"
                aria-labelledby="tour-title"
                aria-describedby="tour-text"
                data-side={pop?.side}
                data-test="tour"
                style={
                    pop
                        ? ({
                              top: pop.top,
                              left: pop.left,
                              '--tour-arrow': `${pop.arrow}px`,
                          } as React.CSSProperties)
                        : { top: 0, left: 0, visibility: 'hidden' }
                }
            >
                <div className="tour-pop__head">
                    <p className="tour-pop__kicker">{t(kicker)}</p>
                    <button
                        type="button"
                        className="tour-pop__close"
                        aria-label={t('tour.close')}
                        data-tip={t('tour.close')}
                        onClick={onEnd}
                        data-test="tour-close"
                    >
                        <CircleX aria-hidden="true" />
                    </button>
                </div>
                <h2 id="tour-title">{t(step.title)}</h2>
                <p id="tour-text">
                    <CodeText text={t(step.text)} />
                </p>
                <div className="tour-pop__foot">
                    <div
                        className="tour-pop__progress"
                        aria-label={t('tour.step', {
                            n: index + 1,
                            total: steps.length,
                        })}
                    >
                        {steps.length <= 14 && (
                            <span className="tour-dots" aria-hidden="true">
                                {steps.map((s, i) => (
                                    <span
                                        key={s.title + i}
                                        className="tour-dots__dot"
                                        data-on={i === index ? '' : undefined}
                                    />
                                ))}
                            </span>
                        )}
                        <span className="tour-pop__count">
                            {index + 1}/{steps.length}
                        </span>
                    </div>
                    <div className="tour-pop__nav">
                        {index > 0 && (
                            <Button
                                variant="neutral"
                                size="sm"
                                onClick={() => setIndex(index - 1)}
                                data-test="tour-prev"
                            >
                                {t('tour.prev')}
                            </Button>
                        )}
                        <Button
                            ref={nextRef}
                            size="sm"
                            onClick={() =>
                                last ? onEnd() : setIndex(index + 1)
                            }
                            data-test={last ? 'tour-done' : 'tour-next'}
                        >
                            {t(last ? 'tour.done' : 'tour.next')}
                            {!last && <ChevronRight aria-hidden="true" />}
                        </Button>
                    </div>
                </div>
            </div>
        </>,
        document.body,
    );
}

/**
 * Tour của trang đang mở: tự chạy lần đầu (chưa xem, không có hộp thoại nào đang mở), trả start() cho nút (i).
 * tour null = trang không có tour.
 */
export function useTour(tour: { key: TourKey; steps: TourStep[] } | null) {
    const { auth } = usePage().props;
    const key = tour?.key ?? null;
    const seen =
        key === null ||
        Boolean(
            (auth.user?.onboarding as { seen?: Record<string, string> } | null)
                ?.seen?.[key],
        );
    const [open, setOpen] = useState<TourStep[] | null>(null);

    const start = useCallback(() => {
        if (!tour) {
            return;
        }

        // chỉ các bước có phần tử trên trang này (hoặc bước giữa màn hình), để số "2/7" đúng
        const available = tour.steps.filter((s) => targets(s) !== null);

        if (available.length) {
            started.add(tour.key);
            markSeen(tour.key);
            setOpen(available);
        }
    }, [tour]);

    // sang trang khác thì đóng tour của trang cũ
    useEffect(() => setOpen(null), [key]);

    useEffect(() => {
        if (seen || key === null || started.has(key)) {
            return;
        }

        // đợi trang dựng xong (data-tour-wait: phần tải sau, như trang Gọi thử API) và không có hộp thoại nào đang mở
        let timer = 0;
        const tryStart = () => {
            if (
                document.querySelector(
                    '[data-tour-wait], [role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]',
                )
            ) {
                timer = window.setTimeout(tryStart, 500);
            } else {
                start();
            }
        };
        timer = window.setTimeout(tryStart, 450);

        return () => window.clearTimeout(timer);
    }, [seen, key, start]);

    const overlay = open ? (
        <Overlay key={key} steps={open} onEnd={() => setOpen(null)} />
    ) : null;

    return { start: tour ? start : null, overlay };
}

/** start() của tour trang đang mở, cho nút (i) ở tiêu đề (components/heading.tsx) */
export const TourContext = createContext<(() => void) | null>(null);

/** Nút (i) sau tiêu đề trang: mở lại tour của trang (mẫu LMS: icon nhạt, không viền, tooltip khi rê chuột) */
export function TourHelp({
    onClick,
    page,
}: {
    onClick: () => void;
    page: string;
}) {
    const t = useT();
    const label = t('tour.replay_page', { page });

    return (
        <button
            type="button"
            className="tour-help"
            aria-label={label}
            data-tip={label}
            data-test="tour-help"
            onClick={onClick}
        >
            <Info aria-hidden="true" />
        </button>
    );
}
