import * as PopoverPrimitive from '@radix-ui/react-popover';
import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { returnFocusForKeyboard } from '@/lib/focus';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import { parseIso, toIso } from '@/lib/iso-date';
import { cn } from '@/lib/utils';

const MOVES: Record<string, [days: number, months: number]> = {
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
    ArrowUp: [-7, 0],
    ArrowDown: [7, 0],
    PageUp: [0, -1],
    PageDown: [0, 1],
};

/** Lưới tháng và lưới năm: 3 cột × 4 hàng */
const PERIOD_MOVES: Record<string, number> = {
    ArrowLeft: -1,
    ArrowRight: 1,
    ArrowUp: -3,
    ArrowDown: 3,
};

type View = 'days' | 'months' | 'years';

const YEARS_PER_PAGE = 12;

/** Bề rộng khung lịch (.calendar) kèm khoảng hở */
const CALENDAR_WIDTH = 340;

/** Lịch mở bên dưới (hoặc bên trên) ô; màn hình thấp không đủ chỗ cho cả hai thì mở sang bên cạnh để không bị cắt đáy */
function sideFor(trigger: HTMLElement | null, height: number) {
    if (!trigger) {
        return 'bottom';
    }

    const box = trigger.getBoundingClientRect();
    const vertical = Math.max(box.top, window.innerHeight - box.bottom);
    const beside = Math.max(box.left, window.innerWidth - box.right);

    return vertical < height && beside >= CALENDAR_WIDTH ? 'right' : 'bottom';
}

/** Đuôi khoá dịch của hai nút mũi tên theo màn đang xem */
const STEP_KEY: Record<View, string> = {
    days: '',
    months: '_year',
    years: '_years',
};

/** Giữ nguyên ngày khi đổi tháng; tháng mới ngắn hơn (31 → tháng 2) thì lấy ngày cuối tháng */
function withMonth(day: Date, year: number, month: number): Date {
    const last = new Date(year, month + 1, 0).getDate();

    return new Date(year, month, Math.min(day.getDate(), last));
}

/**
 * Chọn ngày theo UI Kit (design/ui-kit/kit.js, input[data-tm-date]): không dùng lịch của hệ điều hành.
 * value luôn là yyyy-mm-dd, chỉ phần hiển thị theo ngôn ngữ. Bấm tháng hoặc năm ở đầu lịch để chọn thẳng.
 * Bàn phím: mũi tên, PageUp / PageDown, Enter, Esc (đang chọn tháng, năm thì Esc quay lại lịch ngày).
 */
export function DatePicker({
    id,
    value,
    onChange,
    className,
    trigger,
    label,
    min,
    max,
    presets,
    required = false,
}: {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    className?: string;
    /** Nút bấm riêng thay cho ô ngày: className là toàn bộ kiểu của nút, label là tên đọc lên (như Combobox) */
    trigger?: ReactNode;
    label?: string;
    /** Ngày sớm nhất, muộn nhất chọn được (yyyy-mm-dd) */
    min?: string;
    max?: string;
    /** Nút chọn nhanh ở đầu lịch */
    presets?: { label: string; value: string }[];
    /** Luôn phải có ngày: bỏ nút Xoá */
    required?: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const intl = locale === 'en' ? 'en-US' : 'vi-VN';
    const grid = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const [side, setSide] = useState<'bottom' | 'right'>('bottom');
    const [open, setOpen] = useState(false);
    const [focusDay, setFocusDay] = useState(() => new Date());

    const [view, setView] = useState<View>('days');

    const prefix = id ?? 'date';
    const now = new Date();
    const today = toIso(now);
    const year = focusDay.getFullYear();
    const month = focusDay.getMonth();
    const title = focusDay.toLocaleDateString(intl, {
        month: 'long',
        year: 'numeric',
    });
    // yyyy-mm-dd so sánh như chuỗi là đúng thứ tự ngày
    const outside = (from: string, to = from) =>
        (min !== undefined && to < min) || (max !== undefined && from > max);
    const clamp = (day: Date): Date => {
        const iso = toIso(day);
        const edge =
            min !== undefined && iso < min
                ? min
                : max !== undefined && iso > max
                  ? max
                  : null;

        return (edge && parseIso(edge)) || day;
    };
    /** Cả tháng (hoặc cả năm khi không có tháng) nằm ngoài khoảng chọn được */
    const periodOutside = (y: number, m?: number) =>
        outside(
            toIso(new Date(y, m ?? 0, 1)),
            toIso(new Date(y, (m ?? 11) + 1, 0)),
        );
    // tuần bắt đầu thứ Hai
    const lead = (new Date(year, month, 1).getDay() + 6) % 7;
    const days = Array.from(
        { length: 42 },
        (_, i) => new Date(year, month, 1 - lead + i),
    );
    const weekdays =
        locale === 'en'
            ? ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su']
            : ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

    const monthName = (m: number) => {
        const name = new Date(2024, m, 1).toLocaleDateString(intl, {
            month: 'long',
        });

        return name.charAt(0).toUpperCase() + name.slice(1);
    };

    // ô của màn chọn tháng hoặc chọn năm; chọn xong thì về lịch ngày
    const chosen = parseIso(value);
    const firstYear = Math.floor(year / YEARS_PER_PAGE) * YEARS_PER_PAGE;
    const periods = Array.from({ length: 12 }, (_, i) => {
        const cell =
            view === 'years'
                ? { year: firstYear + i, month }
                : { year, month: i };
        const same = (d: Date | null) =>
            d?.getFullYear() === cell.year &&
            (view === 'years' || d.getMonth() === cell.month);

        return {
            ...cell,
            key: view === 'years' ? `y${cell.year}` : `m${i + 1}`,
            label: view === 'years' ? String(cell.year) : monthName(i),
            selected: same(chosen),
            current: same(now),
            active: same(focusDay),
            disabled:
                view === 'years'
                    ? periodOutside(cell.year)
                    : periodOutside(cell.year, cell.month),
        };
    });
    const activeId = `${prefix}-${
        view === 'days'
            ? toIso(focusDay)
            : view === 'months'
              ? `m${month + 1}`
              : `y${year}`
    }`;

    const moveTo = (toYear: number, toMonth: number) => {
        const target = new Date(toYear, toMonth, 1); // tháng 13 → tháng 1 năm sau

        setFocusDay(
            clamp(withMonth(focusDay, target.getFullYear(), target.getMonth())),
        );
    };

    // ô vừa bấm biến mất khi đổi màn: đưa con trỏ về lưới để phím mũi tên dùng tiếp được
    const show = (next: View) => {
        setView(next);
        grid.current?.focus({ preventScroll: true });
    };
    const toggle = (next: View) => show(view === next ? 'days' : next);

    const pick = (next: string) => {
        setOpen(false);

        if (next !== value) {
            onChange(next);
        }
    };

    /** Mũi tên đầu lịch, PageUp / PageDown: sang tháng, sang năm hoặc sang 12 năm khác */
    const step = (n: number) => {
        if (view === 'days') {
            moveTo(year, month + n);
        } else {
            moveTo(year + n * (view === 'years' ? YEARS_PER_PAGE : 1), month);
        }
    };

    /** Bấm mũi tên đó thì không còn ngày nào chọn được */
    const stepBlocked = (n: number) => {
        if (view === 'days') {
            const target = new Date(year, month + n, 1);

            return periodOutside(target.getFullYear(), target.getMonth());
        }

        if (view === 'months') {
            return periodOutside(year + n);
        }

        const from = firstYear + n * YEARS_PER_PAGE;

        return outside(
            toIso(new Date(from, 0, 1)),
            toIso(new Date(from + YEARS_PER_PAGE - 1, 11, 31)),
        );
    };

    const onPeriodKeyDown = (e: KeyboardEvent) => {
        const move = PERIOD_MOVES[e.key];

        if (move) {
            e.preventDefault();
            moveTo(
                view === 'years' ? year + move : year,
                view === 'years' ? month : month + move,
            );
        } else if (e.key === 'PageUp' || e.key === 'PageDown') {
            e.preventDefault();
            step(e.key === 'PageUp' ? -1 : 1);
        } else if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            show('days');
        }
    };

    const onGridKeyDown = (e: KeyboardEvent) => {
        if (view !== 'days') {
            onPeriodKeyDown(e);

            return;
        }

        const move = MOVES[e.key];

        if (move) {
            e.preventDefault();

            if (move[1]) {
                step(move[1]);
            } else {
                setFocusDay(
                    clamp(new Date(year, month, focusDay.getDate() + move[0])),
                );
            }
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
                    setFocusDay(clamp(parseIso(value) ?? new Date()));
                    setView('days');
                    setSide(sideFor(button.current, presets ? 480 : 430));
                }

                setOpen(next);
            }}
        >
            <PopoverPrimitive.Trigger
                ref={button}
                id={id}
                aria-label={label}
                data-tip={trigger ? label : undefined}
                className={trigger ? className : cn(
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
                {trigger ?? (<>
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
                </>)}
            </PopoverPrimitive.Trigger>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    onCloseAutoFocus={returnFocusForKeyboard}
                    side={side}
                    align="start"
                    sideOffset={6}
                    collisionPadding={8}
                    aria-label={t('calendar.pick')}
                    className="popover calendar"
                    // vị trí do Radix đặt ở khung ngoài
                    style={{ position: 'static', maxWidth: 'calc(100vw - 16px)', maxHeight: 'var(--radix-popover-content-available-height)', overflowY: 'auto' }}
                    onEscapeKeyDown={(e) => {
                        if (view !== 'days') {
                            e.preventDefault();
                            show('days');
                        }
                    }}
                    onOpenAutoFocus={(e) => {
                        e.preventDefault();
                        grid.current?.focus({ preventScroll: true });
                    }}
                >
                    {presets && (
                        <div className="calendar__presets">
                            {presets.map((p) => (
                                <button
                                    key={p.value}
                                    type="button"
                                    className="chip"
                                    aria-pressed={p.value === value}
                                    onClick={() => pick(p.value)}
                                >
                                    {p.label}
                                </button>
                            ))}
                        </div>
                    )}
                    <div className="calendar__head">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label={t(`calendar.prev${STEP_KEY[view]}`)}
                            disabled={stepBlocked(-1)}
                            onClick={() => step(-1)}
                        >
                            <ChevronLeft />
                        </Button>
                        <div className="calendar__title">
                            <button
                                type="button"
                                className="calendar__switch"
                                aria-expanded={view === 'months'}
                                aria-label={`${t('calendar.pick_month')}: ${monthName(month)}`}
                                onClick={() => toggle('months')}
                            >
                                {monthName(month)}
                                <ChevronDown aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                className="calendar__switch"
                                aria-expanded={view === 'years'}
                                aria-label={`${t('calendar.pick_year')}: ${year}`}
                                onClick={() => toggle('years')}
                            >
                                {year}
                                <ChevronDown aria-hidden="true" />
                            </button>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            aria-label={t(`calendar.next${STEP_KEY[view]}`)}
                            disabled={stepBlocked(1)}
                            onClick={() => step(1)}
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                    <div
                        ref={grid}
                        className={cn(
                            'calendar__grid',
                            view !== 'days' && 'calendar__grid--period',
                        )}
                        role="grid"
                        tabIndex={0}
                        aria-label={
                            view === 'days'
                                ? title
                                : t(
                                      view === 'months'
                                          ? 'calendar.pick_month'
                                          : 'calendar.pick_year',
                                  )
                        }
                        aria-activedescendant={activeId}
                        onKeyDown={onGridKeyDown}
                    >
                        {view === 'days' &&
                            weekdays.map((d) => (
                                <div
                                    key={d}
                                    className="calendar__dow"
                                    role="columnheader"
                                >
                                    {d}
                                </div>
                            ))}
                        {view === 'days' &&
                            days.map((d) => {
                                const iso = toIso(d);

                                return (
                                    <button
                                        key={iso}
                                        id={`${prefix}-${iso}`}
                                        type="button"
                                        role="gridcell"
                                        tabIndex={-1}
                                        disabled={outside(iso)}
                                        aria-selected={iso === value}
                                        aria-label={d.toLocaleDateString(intl, {
                                            weekday: 'long',
                                            day: 'numeric',
                                            month: 'long',
                                            year: 'numeric',
                                        })}
                                        className={cn(
                                            'calendar__day',
                                            d.getMonth() !== month &&
                                                'is-other',
                                            iso === today && 'is-today',
                                            iso === toIso(focusDay) &&
                                                'is-active',
                                        )}
                                        onClick={() => pick(iso)}
                                    >
                                        {d.getDate()}
                                    </button>
                                );
                            })}
                        {view !== 'days' &&
                            periods.map((p) => (
                                <button
                                    key={p.key}
                                    id={`${prefix}-${p.key}`}
                                    type="button"
                                    role="gridcell"
                                    tabIndex={-1}
                                    disabled={p.disabled}
                                    aria-selected={p.selected}
                                    className={cn(
                                        'calendar__day',
                                        p.current && 'is-today',
                                        p.active && 'is-active',
                                    )}
                                    onClick={() => {
                                        moveTo(p.year, p.month);
                                        show('days');
                                    }}
                                >
                                    {p.label}
                                </button>
                            ))}
                    </div>
                    {(!required || !outside(today)) && (
                        <div className="calendar__foot">
                            {!required && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => pick('')}
                                >
                                    {t('calendar.clear')}
                                </Button>
                            )}
                            {!outside(today) && (
                                <Button
                                    type="button"
                                    variant="soft"
                                    size="sm"
                                    className="ml-auto"
                                    onClick={() => pick(today)}
                                >
                                    {t('calendar.today')}
                                </Button>
                            )}
                        </div>
                    )}
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
