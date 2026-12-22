import { Minus, Plus, RotateCcw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { applyPreferences, usePreferences } from '@/hooks/use-preferences';
import { useT } from '@/lib/i18n';

/** Khớp Preferences::TEXT_SIZE, TEXT_SIZE_MIN, TEXT_SIZE_MAX. */
const DEFAULT = 15;
const MIN = 12;
const MAX = 24;

const parse = (text: string): number | null => {
    const n = /^\d+$/.test(text.trim()) ? Number(text) : NaN;

    return n >= MIN && n <= MAX ? n : null;
};

/**
 * Cỡ chữ gốc của cả app. Đổi số là thấy ngay trên trang đang xem;
 * ngừng gõ hoặc ngừng bấm một lát mới lưu, để bấm liên tiếp chỉ gửi một lần.
 */
export default function TextSize() {
    const t = useT();
    const { preferences, update } = usePreferences();
    const [draft, setDraft] = useState<string | null>(null);
    const text = draft ?? String(preferences.text_size);
    const size = parse(text);
    const pending = useRef<(() => void) | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    const flush = () => {
        clearTimeout(timer.current);
        pending.current?.();
        pending.current = null;
    };

    // rời trang khi chưa kịp lưu thì lưu luôn
    useEffect(() => flush, []);

    const change = (next: string) => {
        const n = parse(next);

        setDraft(next);
        clearTimeout(timer.current);
        pending.current = null;

        if (n === null) {
            return;
        }

        applyPreferences({ ...preferences, text_size: n });
        pending.current = () => {
            setDraft(null);

            if (n !== preferences.text_size) {
                update({ text_size: n });
            }
        };
        timer.current = setTimeout(flush, 600);
    };

    const step = (by: number) =>
        change(
            String(
                Math.min(
                    MAX,
                    Math.max(MIN, (size ?? preferences.text_size) + by),
                ),
            ),
        );

    return (
        <div className="set-row">
            <label className="label-col" htmlFor="text-size">
                {t('preferences.text_size')}
            </label>
            <div className="grid flex-[1_1_300px] content-start gap-2">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="stepper">
                        <button
                            type="button"
                            aria-label={t('preferences.text_size_down')}
                            data-tip={t('preferences.text_size_down')}
                            disabled={size === MIN}
                            onClick={() => step(-1)}
                        >
                            <Minus className="size-5" aria-hidden="true" />
                        </button>
                        <label className="stepper__value">
                            <input
                                id="text-size"
                                type="text"
                                inputMode="numeric"
                                maxLength={2}
                                autoComplete="off"
                                value={text}
                                aria-invalid={size === null}
                                aria-describedby="text-size-note"
                                onChange={(e) => change(e.target.value)}
                                onBlur={flush}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        flush();
                                    } else if (e.key === 'ArrowUp') {
                                        e.preventDefault();
                                        step(1);
                                    } else if (e.key === 'ArrowDown') {
                                        e.preventDefault();
                                        step(-1);
                                    }
                                }}
                            />
                            <span>px</span>
                        </label>
                        <button
                            type="button"
                            aria-label={t('preferences.text_size_up')}
                            data-tip={t('preferences.text_size_up')}
                            disabled={size === MAX}
                            onClick={() => step(1)}
                        >
                            <Plus className="size-5" aria-hidden="true" />
                        </button>
                    </div>
                    {size !== DEFAULT && (
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={() => change(String(DEFAULT))}
                        >
                            <RotateCcw aria-hidden="true" />
                            {t('preferences.text_size_reset')}
                        </Button>
                    )}
                </div>
                <InputError
                    message={
                        size === null
                            ? t('preferences.text_size_error')
                            : undefined
                    }
                />
                <p className="note" id="text-size-note">
                    {t('preferences.text_size_note')}
                </p>
            </div>
        </div>
    );
}
