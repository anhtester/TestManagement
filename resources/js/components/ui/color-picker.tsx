import * as PopoverPrimitive from '@radix-ui/react-popover';
import { useState } from 'react';
import type { KeyboardEvent, PointerEvent, ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { returnFocusForKeyboard } from '@/lib/focus';
import { hexToHsv, hsvToHex, normHex } from '@/lib/color';
import type { Hsv } from '@/lib/color';
import { useT } from '@/lib/i18n';

const clamp = (n: number, max = 1) => Math.min(max, Math.max(0, n));

/**
 * Bảng chọn màu tuỳ ý, tự vẽ (rule giao-dien: không dùng input[type=color]). Kéo chuột, chạm, hoặc phím mũi tên
 * (giữ Shift để đi nhanh); gõ mã màu cũng được.
 */
export default function ColorPicker({
    value,
    onChange,
    onClose,
    trigger,
}: {
    /** "#RRGGBB" */
    value: string;
    /** Gọi liên tục khi đang kéo, để xem trước */
    onChange: (hex: string) => void;
    /** Đóng bảng sau khi đã đổi màu: lúc nên lưu */
    onClose?: (hex: string) => void;
    trigger: ReactNode;
}) {
    const t = useT();
    const [hsv, setHsv] = useState<Hsv>(() => hexToHsv(value));
    const [text, setText] = useState(value);
    const [changed, setChanged] = useState(false);
    const hex = hsvToHex(hsv);

    const pick = (next: Hsv) => {
        setHsv(next);
        setText(hsvToHex(next));
        setChanged(true);
        onChange(hsvToHex(next));
    };

    /** Kéo trong khung: đổi vị trí con trỏ ra 0–1 theo hai chiều */
    const drag =
        (apply: (x: number, y: number) => void) =>
        (e: PointerEvent<HTMLElement>) => {
            if (e.type === 'pointerdown') {
                e.currentTarget.setPointerCapture(e.pointerId);
            } else if (!e.currentTarget.hasPointerCapture(e.pointerId)) {
                return;
            }

            const box = e.currentTarget.getBoundingClientRect();
            apply(
                clamp((e.clientX - box.left) / box.width),
                clamp((e.clientY - box.top) / box.height),
            );
        };

    const arrows =
        (apply: (x: number, y: number) => void) =>
        (e: KeyboardEvent<HTMLElement>) => {
            const move = {
                ArrowLeft: [-1, 0],
                ArrowRight: [1, 0],
                ArrowUp: [0, 1],
                ArrowDown: [0, -1],
            }[e.key];

            if (move) {
                e.preventDefault();
                const step = e.shiftKey ? 10 : 1;
                apply(move[0] * step, move[1] * step);
            }
        };

    const area = drag((x, y) => pick({ ...hsv, s: x, v: 1 - y }));
    const hue = drag((x) => pick({ ...hsv, h: Math.min(359, x * 360) }));

    return (
        <PopoverPrimitive.Root
            onOpenChange={(open) => {
                if (open) {
                    setHsv(hexToHsv(value));
                    setText(value);
                    setChanged(false);
                } else if (changed) {
                    onClose?.(hex);
                }
            }}
        >
            <PopoverPrimitive.Trigger asChild>
                {trigger}
            </PopoverPrimitive.Trigger>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    onCloseAutoFocus={returnFocusForKeyboard}
                    align="start"
                    sideOffset={6}
                    collisionPadding={8}
                    className="popover picker"
                    aria-label={t('color.title')}
                    data-test="color-picker"
                    // vị trí do Radix đặt ở khung ngoài
                    style={{ position: 'static' }}
                >
                    <div
                        className="picker__area"
                        role="slider"
                        tabIndex={0}
                        aria-label={t('color.shade')}
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={Math.round(hsv.s * 100)}
                        aria-valuetext={hex}
                        style={{
                            backgroundColor: hsvToHex({ h: hsv.h, s: 1, v: 1 }),
                        }}
                        onPointerDown={area}
                        onPointerMove={area}
                        onKeyDown={arrows((x, y) =>
                            pick({
                                ...hsv,
                                s: clamp(hsv.s + x / 100),
                                v: clamp(hsv.v + y / 100),
                            }),
                        )}
                    >
                        <span
                            className="picker__thumb"
                            style={{
                                left: `${hsv.s * 100}%`,
                                top: `${(1 - hsv.v) * 100}%`,
                                background: hex,
                            }}
                        />
                    </div>
                    <div
                        className="picker__hue"
                        role="slider"
                        tabIndex={0}
                        aria-label={t('color.hue')}
                        aria-valuemin={0}
                        aria-valuemax={359}
                        aria-valuenow={Math.round(hsv.h)}
                        onPointerDown={hue}
                        onPointerMove={hue}
                        onKeyDown={arrows((x, y) =>
                            pick({ ...hsv, h: clamp(hsv.h + x + y, 359) }),
                        )}
                    >
                        <span
                            className="picker__thumb"
                            style={{
                                left: `${(hsv.h / 360) * 100}%`,
                                top: '50%',
                                background: hsvToHex({ h: hsv.h, s: 1, v: 1 }),
                            }}
                        />
                    </div>
                    <div className="picker__code">
                        <span
                            className="dot"
                            aria-hidden="true"
                            style={{ background: hex }}
                        />
                        <Input
                            value={text}
                            maxLength={7}
                            spellCheck={false}
                            aria-label={t('color.code')}
                            aria-invalid={
                                normHex(text) === null ? true : undefined
                            }
                            className="font-mono"
                            data-test="color-code"
                            onChange={(e) => {
                                setText(e.target.value);
                                const code = normHex(e.target.value);

                                if (code) {
                                    setHsv(hexToHsv(code));
                                    setChanged(true);
                                    onChange(code);
                                }
                            }}
                        />
                        <PopoverPrimitive.Close className="btn btn-outline">
                            {t('color.done')}
                        </PopoverPrimitive.Close>
                    </div>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
