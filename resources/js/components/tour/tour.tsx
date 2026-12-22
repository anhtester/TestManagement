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
import { createPortal } from 'react-dom';
import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';
import type { TourKey, TourStep } from '@/lib/tours';

/**
 * Tour hướng dẫn từng bước, cùng kiểu atTour của AnhTester LMS (.claude/plans/23-onboarding-tour.md của repo LMS; người
 * dùng gửi ảnh mẫu 22-12-2026): phủ tối khoét lỗ quanh phần tử, hộp gợi ý có nhãn nhỏ, nút ⓧ, mũi nhọn chỉ vào phần tử,
 * chấm tiến độ và nút Tiếp nhỏ gọn. Hộp đặt dưới / trên / bên phải; phần tử cao hơn chỗ trống thì cuộn lên sát thanh trên
 * cùng và chỉ khoanh phần đầu. Bước không có phần tử tự bỏ qua; el là mảng thì khoanh hợp các khung.
 * Esc đóng, ← / → lui tới. Đã xem lưu theo tài khoản (POST /onboarding) ngay khi tour hiện.
 */

type Box = { top: number; left: number; width: number; height: number };
type Pop = { top: number; left: number; side: string; arrow: number };

const PAD = 6;
const GAP = 14;
const EDGE = 12;
const RADIUS = 12;
/** Phần đầu tối thiểu còn khoanh khi phần tử quá cao */
const MIN_HEAD = 56;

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

function union(els: Element[]): Box {
    const rects = els.map((e) => e.getBoundingClientRect());
    // khung sát mép màn hình (cột menu): giữ trong màn hình để viền không bị lẹm
    const top = Math.max(2, Math.min(...rects.map((r) => r.top)) - PAD);
    const left = Math.max(2, Math.min(...rects.map((r) => r.left)) - PAD);
    const bottom = Math.min(
        window.innerHeight - 2,
        Math.max(...rects.map((r) => r.bottom)) + PAD,
    );
    const right = Math.min(
        window.innerWidth - 2,
        Math.max(...rects.map((r) => r.right)) + PAD,
    );

    return { top, left, width: right - left, height: bottom - top };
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

async function settle(els: Element[]): Promise<void> {
    let last = '';
    let still = 0;

    for (let i = 0; i < 90 && still < 3; i++) {
        await new Promise((done) => requestAnimationFrame(done));
        const now = JSON.stringify(union(els));
        still = now === last ? still + 1 : 0;
        last = now;
    }
}

/** Cuộn phần tử vào màn hình: vừa thì để giữa, cao quá nửa màn hình thì đưa mép trên xuống sát thanh trên cùng */
async function reveal(els: Element[], forceTop = false): Promise<void> {
    const box = union(els);
    const tall = box.height > window.innerHeight * 0.5;
    const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches
        ? 'auto'
        : 'smooth';

    if (forceTop || tall) {
        const delta = box.top - (topInset() + EDGE + PAD);

        if (Math.abs(delta) > 4) {
            // phần tử nằm trong khung cuộn riêng (cột menu) thì để trình duyệt tự cuộn khung đó
            const html = els[0] as HTMLElement;
            const margin = html.style.scrollMarginTop;
            html.style.scrollMarginTop = `${topInset() + EDGE + PAD}px`;
            html.scrollIntoView({ block: 'start', behavior });
            html.style.scrollMarginTop = margin;
        }
    } else if (
        box.top < topInset() + EDGE ||
        box.top + box.height > window.innerHeight - EDGE
    ) {
        els[0].scrollIntoView({ block: 'center', behavior });
    }

    await settle(els);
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

    /** Đo và đặt; trả về bên đã đặt ('float' = không có chỗ cạnh phần tử) */
    const place = useCallback((): string => {
        const els = targets(step);
        const el = popRef.current;
        let target = els && els.length ? union(els) : null;

        if (!el) {
            return 'none';
        }

        const w = el.offsetWidth;
        const h = el.offsetHeight;
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const centerOf = (b: Box) => b.left + b.width / 2;
        let next: Pop;

        if (!target) {
            next = {
                top: Math.max(EDGE, (vh - h) / 2),
                left: Math.max(EDGE, (vw - w) / 2),
                side: 'center',
                arrow: 0,
            };
        } else {
            const left = Math.min(
                Math.max(EDGE, centerOf(target) - w / 2),
                vw - w - EDGE,
            );
            const arrow = Math.min(
                Math.max(20, centerOf(target) - left),
                w - 20,
            );
            const below = target.top + target.height + GAP;
            const above = target.top - GAP - h;
            // chỗ cho phần đầu của phần tử cao: khoanh phần đầu, hộp ngay bên dưới (LMS đã gặp ở khối cao hơn màn hình)
            const headRoom = vh - EDGE - h - GAP - target.top;

            if (below + h <= vh - EDGE) {
                next = { top: below, left, side: 'bottom', arrow };
            } else if (above >= topInset() + EDGE) {
                next = { top: above, left, side: 'top', arrow };
            } else if (target.left + target.width + GAP + w <= vw - EDGE) {
                // cột menu cao gần hết màn hình: đặt bên phải
                const top = Math.min(
                    Math.max(topInset() + EDGE, target.top),
                    vh - h - EDGE,
                );
                next = {
                    top,
                    left: target.left + target.width + GAP,
                    side: 'right',
                    arrow: Math.min(
                        Math.max(20, target.top + 24 - top),
                        h - 20,
                    ),
                };
            } else if (headRoom >= MIN_HEAD) {
                target = { ...target, height: headRoom };
                next = {
                    top: target.top + headRoom + GAP,
                    left,
                    side: 'bottom',
                    arrow,
                };
            } else {
                next = {
                    top: vh - h - EDGE,
                    left: Math.max(EDGE, (vw - w) / 2),
                    side: 'float',
                    arrow: 0,
                };
            }
        }

        setBox(target);
        setPop(next);

        return next.side;
    }, [step]);

    useEffect(() => {
        let cancelled = false;
        const els = targets(step);

        setPop(null);
        void (async () => {
            if (els && els.length) {
                await reveal(els);
            }

            // không có chỗ cạnh phần tử: đưa phần tử lên sát thanh trên cùng rồi đặt lại
            if (!cancelled && place() === 'float' && els && els.length) {
                await reveal(els, true);
            }

            if (!cancelled) {
                place();
                nextRef.current?.focus({ preventScroll: true });
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [step, place]);

    // đổi cỡ, cuộn (cả khung cuộn riêng như cột menu): đặt lại, không cuộn thêm
    useLayoutEffect(() => {
        const again = () => void place();
        window.addEventListener('resize', again);
        window.addEventListener('scroll', again, true);

        return () => {
            window.removeEventListener('resize', again);
            window.removeEventListener('scroll', again, true);
        };
    }, [place]);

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
                        {steps.length <= 12 && (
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
