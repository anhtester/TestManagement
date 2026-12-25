import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

const GAP = 8;
const EDGE = 8;

type Tip = { text: string; target: Element };

/**
 * Tooltip cho mọi phần tử có [data-tip], vẽ nổi trên cùng (portal, position: fixed): không bị khung có overflow (bảng
 * cuộn ngang, hộp thoại) cắt mất (người dùng báo 22-12-2026). Mặc định nằm trên; sát mép trên thì lật xuống dưới, luôn
 * nằm trong màn hình. Trang UI Kit tĩnh vẫn dùng bản CSS (::after); app tắt bản đó qua html[data-tip-layer].
 */
export default function TipLayer() {
    const [tip, setTip] = useState<Tip | null>(null);
    const box = useRef<HTMLDivElement>(null);
    const [place, setPlace] = useState<{ left: number; top: number } | null>(
        null,
    );

    useEffect(() => {
        document.documentElement.setAttribute('data-tip-layer', '');
        const find = (e: Event) =>
            (e.target as Element | null)?.closest?.('[data-tip]') ?? null;
        const show = (e: Event) => {
            const el = find(e);
            const text = el?.getAttribute('data-tip');

            if (el && text) {
                setTip({ text, target: el });
            }
        };
        const hide = (e: Event) => {
            const el = find(e);
            const next = (e as PointerEvent | FocusEvent)
                .relatedTarget as Element | null;

            // còn ở trong phần tử đó (rê qua icon con) thì giữ
            if (el && !(next && el.contains(next))) {
                setTip((t) => (t?.target === el ? null : t));
            }
        };
        const clear = () => setTip(null);

        // chữ đổi ngay lúc đang trỏ vào (Sao chép → Đã sao chép): bấm chuột đã xoá tooltip nên phải hiện lại
        const live = new MutationObserver((changes) => {
            for (const { target } of changes) {
                const el = target as Element;
                const text = el.getAttribute('data-tip');

                if (
                    text &&
                    el.matches('[data-tip-live]:is(:hover, :focus-visible)')
                ) {
                    setTip({ text, target: el });
                }
            }
        });

        live.observe(document.body, {
            subtree: true,
            attributeFilter: ['data-tip'],
        });
        document.addEventListener('pointerover', show);
        document.addEventListener('pointerout', hide);
        document.addEventListener('focusin', show);
        document.addEventListener('focusout', hide);
        // cuộn, bấm, gõ phím: tooltip cũ không còn đúng chỗ
        window.addEventListener('scroll', clear, true);
        document.addEventListener('pointerdown', clear);
        document.addEventListener('keydown', clear);

        return () => {
            document.documentElement.removeAttribute('data-tip-layer');
            live.disconnect();
            document.removeEventListener('pointerover', show);
            document.removeEventListener('pointerout', hide);
            document.removeEventListener('focusin', show);
            document.removeEventListener('focusout', hide);
            window.removeEventListener('scroll', clear, true);
            document.removeEventListener('pointerdown', clear);
            document.removeEventListener('keydown', clear);
        };
    }, []);

    // phần tử biến mất (đổi trang, đóng hộp thoại) thì tooltip cũng đi
    useEffect(() => {
        if (!tip) {
            return;
        }

        const timer = window.setInterval(() => {
            if (!tip.target.isConnected) {
                setTip(null);
            }
        }, 300);

        return () => window.clearInterval(timer);
    }, [tip]);

    useLayoutEffect(() => {
        if (!tip || !box.current) {
            setPlace(null);

            return;
        }

        const r = tip.target.getBoundingClientRect();
        const b = box.current.getBoundingClientRect();
        const above = r.top - GAP - b.height;
        const top = above >= EDGE ? above : r.bottom + GAP;
        const left = Math.min(
            Math.max(EDGE, r.left + r.width / 2 - b.width / 2),
            window.innerWidth - b.width - EDGE,
        );
        setPlace({ left, top });
    }, [tip]);

    return tip
        ? createPortal(
              <div
                  ref={box}
                  role="tooltip"
                  className="tip-layer"
                  style={
                      place
                          ? { left: place.left, top: place.top }
                          : { left: 0, top: 0, visibility: 'hidden' }
                  }
              >
                  {tip.text}
              </div>,
              document.body,
          )
        : null;
}
