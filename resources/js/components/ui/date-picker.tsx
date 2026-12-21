import * as PopoverPrimitive from '@radix-ui/react-popover';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Date → yyyy-mm-dd theo giờ máy người dùng (toISOString lệch ngày vì đổi sang UTC) */
function toIso(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function parseIso(value: string): Date | null {
    return /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T00:00:00`)
        : null;
}

const MOVES: Record<string, [days: number, months: number]> = {
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
    ArrowUp: [-7, 0],
    ArrowDown: [7, 0],
    PageUp: [0, -1],
    PageDown: [0, 1],
};

/**
 * Chọn ngày theo UI Kit (design/ui-kit/kit.js, input[data-tm-date]): không dùng lịch của hệ điều hành.
 * value luôn là yyyy-mm-dd, chỉ phần hiển thị theo ngôn ngữ. Bàn phím: mũi tên, PageUp / PageDown, Enter, Esc.
 */
export function DatePicker({
    id,
    value,
    onChange,
    className,
}: {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    className?: string;
}) {
    const t = useT();
    const locale = useLocale();
    const intl = locale === 'en' ? 'en-US' : 'vi-VN';
    const grid = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const [focusDay, setFocusDay] = useState(() => new Date());

    const today = toIso(new Date());
    const month = focusDay.getMonth();
    const title = focusDay.toLocaleDateString(intl, {
        month: 'long',
        year: 'numeric',
    });
    // tuần bắt đầu thứ Hai
    const lead = (new Date(focusDay.getFullYear(), month, 1).getDay() + 6) % 7;
    const days = Array.from(
        { length: 42 },
        (_, i) => new Date(focusDay.getFullYear(), month, 1 - lead + i),
    );
    const weekdays =
        locale === 'en'
            ? ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su']
            : ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

    const pick = (next: string) => {
        setOpen(false);

        if (next !== value) {
            onChange(next);
        }
    };

    const stepMonth = (step: number) =>
        setFocusDay(new Date(focusDay.getFullYear(), month + step, 1));

    const onGridKeyDown = (e: KeyboardEvent) => {
        const move = MOVES[e.key];

        if (move) {
            e.preventDefault();
            setFocusDay(
                new Date(
                    focusDay.getFullYear(),
                    month + move[1],
                    focusDay.getDate() + move[0],
                ),
            );
        } else if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            pick(toIso(focusDay));
        }
    };

    return (
        <PopoverPrimitive.Root
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    setFocusDay(parseIso(value) ?? new Date());
                }

                setOpen(next);
            }}
        >
            <PopoverPrimitive.Trigger
                id={id}
                className={cn(
                    'select date-trigger w-full data-[state=open]:border-[var(--accent)] data-[state=open]:shadow-[0_0_0_3px_var(--focus)]',
                    className,
                )}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        e.currentTarget.click();
                    }
                }}
            >
                <span
                    className={cn('dropdown__value', !value && 'is-placeholder')}
                >
                    {value
                        ? formatDate(value, locale)
                        : t('calendar.placeholder')}
                </span>
                <CalendarDays
                    className="size-5 shrink-0 text-[var(--muted)]"
                    aria-hidden="true"
                />
            </PopoverPrimitive.Trigger>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    align="start"
                    sideOffset={6}
                    collisionPadding={8}
                    aria-label={t('calendar.pick')}
                    className="popover calendar"
                    // vị trí do Radix đặt ở khung ngoài
                    style={{ position: 'static', maxWidth: 'calc(100vw - 16px)' }}
                    onOpenAutoFocus={(e) => {
                        e.preventDefault();
                        grid.current?.focus({ preventScroll: true });
                    }}
                >
                    <div className="calendar__head">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label={t('calendar.prev')}
                            onClick={() => stepMonth(-1)}
                        >
                            <ChevronLeft />
                        </Button>
                        <div className="calendar__title" aria-live="polite">
                            {title.charAt(0).toUpperCase() + title.slice(1)}
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label={t('calendar.next')}
                            onClick={() => stepMonth(1)}
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                    <div
                        ref={grid}
                        className="calendar__grid"
                        role="grid"
                        tabIndex={0}
                        aria-label={title}
                        aria-activedescendant={`${id ?? 'date'}-${toIso(focusDay)}`}
                        onKeyDown={onGridKeyDown}
                    >
                        {weekdays.map((d) => (
                            <div
                                key={d}
                                className="calendar__dow"
                                role="columnheader"
                            >
                                {d}
                            </div>
                        ))}
                        {days.map((d) => {
                            const iso = toIso(d);

                            return (
                                <button
                                    key={iso}
                                    id={`${id ?? 'date'}-${iso}`}
                                    type="button"
                                    role="gridcell"
                                    tabIndex={-1}
                                    aria-selected={iso === value}
                                    aria-label={d.toLocaleDateString(intl, {
                                        weekday: 'long',
                                        day: 'numeric',
                                        month: 'long',
                                        year: 'numeric',
                                    })}
                                    className={cn(
                                        'calendar__day',
                                        d.getMonth() !== month && 'is-other',
                                        iso === today && 'is-today',
                                        iso === toIso(focusDay) && 'is-active',
                                    )}
                                    onClick={() => pick(iso)}
                                >
                                    {d.getDate()}
                                </button>
                            );
                        })}
                    </div>
                    <div className="calendar__foot">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => pick('')}
                        >
                            {t('calendar.clear')}
                        </Button>
                        <Button
                            type="button"
                            variant="soft"
                            size="sm"
                            onClick={() => pick(today)}
                        >
                            {t('calendar.today')}
                        </Button>
                    </div>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
