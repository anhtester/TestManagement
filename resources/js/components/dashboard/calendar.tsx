import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Flag } from 'lucide-react';
import { useState } from 'react';
import { Section } from '@/components/dashboard/section';
import LoadState from '@/components/load-state';
import { TicketStatusPill, TypeIcon } from '@/components/tickets/pills';
import { ticketUrl } from '@/components/tickets/ticket-card';
import { Button } from '@/components/ui/button';
import { useJson } from '@/hooks/use-json';
import { useStored } from '@/hooks/use-stored';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import type { Locale } from '@/types/preferences';
import type {
    StatusInfo,
    TicketStatus,
    TicketType,
    TypeInfo,
} from '@/types/ticket';

type Event = { date: string; project: string; title: string; done: boolean } & (
    | { kind: 'milestone'; slug: string }
    | {
          kind: 'ticket';
          number: number;
          key: string;
          type: TicketType;
          type_info: TypeInfo | null;
          status: TicketStatus;
          status_info: StatusInfo | null;
      }
);
type Month = { events: Event[]; more: number };

/** Date → yyyy-mm-dd theo giờ máy người dùng (toISOString lệch ngày vì đổi sang UTC) */
const iso = (d: Date) =>
    [d.getFullYear(), d.getMonth() + 1, d.getDate()]
        .map((n) => String(n).padStart(2, '0'))
        .join('-');

const WEEKDAYS: Record<Locale, string[]> = {
    vi: ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'],
    en: ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'],
};

const url = (e: Event) =>
    e.kind === 'ticket'
        ? ticketUrl(e.project, e.number)
        : `/projects/${e.project}/plans/${e.slug}`;

const overdue = (e: Event, today: string) =>
    e.kind === 'ticket' && !e.done && e.date < today;

/** Các việc của một ngày, dưới lưới lịch */
function DayList({ events, today }: { events: Event[]; today: string }) {
    const t = useT();

    return (
        <ul className="grid gap-3" data-test="calendar-day">
            {events.map((e) => (
                <li
                    key={url(e)}
                    className="flex flex-wrap items-center gap-x-3 gap-y-1"
                >
                    {e.kind === 'milestone' ? (
                        <Flag
                            className="size-4 shrink-0 text-[var(--accent)]"
                            aria-hidden="true"
                        />
                    ) : (
                        <TypeIcon type={e.type} info={e.type_info} />
                    )}
                    <Link className="text-link font-mono" href={url(e)}>
                        {e.kind === 'ticket' ? e.key : e.project}
                    </Link>
                    <span className="min-w-0 flex-1 basis-[160px] break-words">
                        {e.kind === 'milestone'
                            ? t('dashboard.release_name', { name: e.title })
                            : e.title}
                    </span>
                    {overdue(e, today) && (
                        <span className="pill pill-red">
                            {t('dashboard.calendar_overdue')}
                        </span>
                    )}
                    {e.kind === 'ticket' && (
                        <TicketStatusPill
                            status={e.status}
                            info={e.status_info}
                        />
                    )}
                </li>
            ))}
        </ul>
    );
}

function MonthGrid({
    month,
    mine,
    day,
    onPick,
}: {
    /** Ngày đầu tháng */
    month: Date;
    mine: boolean;
    day: string;
    onPick: (day: string) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const { data, failed, retry } = useJson<Month>(
        `/dashboard/calendar?month=${iso(month).slice(0, 7)}${mine ? '&mine=1' : ''}`,
    );
    const today = iso(new Date());
    // tuần bắt đầu thứ Hai; máy chủ trả đủ 6 tuần, chỉ hiện các tuần có ngày của tháng này
    const lead = (month.getDay() + 6) % 7;
    const length = new Date(
        month.getFullYear(),
        month.getMonth() + 1,
        0,
    ).getDate();
    const days = Array.from(
        { length: Math.ceil((lead + length) / 7) * 7 },
        (_, i) => new Date(month.getFullYear(), month.getMonth(), 1 - lead + i),
    );
    const on = (key: string) =>
        (data?.events ?? []).filter((e) => e.date === key);
    const picked = on(day);

    return (
        <>
            <div className="agenda" aria-busy={!data && !failed}>
                {WEEKDAYS[locale].map((d) => (
                    <span key={d} className="agenda__dow" aria-hidden="true">
                        {d}
                    </span>
                ))}
                {days.map((d) => {
                    const key = iso(d);
                    const events = on(key);

                    return (
                        <button
                            key={key}
                            type="button"
                            className="agenda__day"
                            data-other={
                                d.getMonth() !== month.getMonth() || undefined
                            }
                            data-today={key === today || undefined}
                            aria-pressed={key === day}
                            aria-label={`${formatDate(key, locale)}: ${t('dashboard.calendar_count', { count: events.length })}`}
                            onClick={() => onPick(key)}
                            data-test={`day-${key}`}
                        >
                            <span className="agenda__date">{d.getDate()}</span>
                            {/* khung rộng: tên việc; khung hẹp: chấm màu và số việc */}
                            {events
                                .slice(0, events.length > 3 ? 2 : 3)
                                .map((e) => (
                                    <span
                                        key={url(e)}
                                        className="agenda__item"
                                        data-kind={e.kind}
                                        data-done={e.done || undefined}
                                        data-late={
                                            overdue(e, today) || undefined
                                        }
                                    >
                                        {e.kind === 'milestone' ? (
                                            <Flag
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        <span>
                                            {e.kind === 'ticket'
                                                ? e.key
                                                : e.title}
                                        </span>
                                    </span>
                                ))}
                            {events.length > 3 && (
                                <span className="agenda__more">
                                    +{events.length - 2}
                                </span>
                            )}
                            {events.length > 0 && (
                                <span
                                    className="agenda__dot"
                                    data-late={
                                        events.some((e) => overdue(e, today)) ||
                                        undefined
                                    }
                                >
                                    {events.length}
                                </span>
                            )}
                        </button>
                    );
                })}
            </div>
            {failed || !data ? (
                <LoadState
                    failed={failed}
                    error={t('dashboard.load_error')}
                    onRetry={retry}
                />
            ) : (
                <div className="grid gap-3" aria-live="polite">
                    <strong>{formatDate(day, locale)}</strong>
                    {picked.length > 0 ? (
                        <DayList events={picked} today={today} />
                    ) : (
                        <p className="muted">{t('dashboard.calendar_empty')}</p>
                    )}
                    {data.more > 0 && (
                        <p className="muted">
                            {t('dashboard.calendar_more', {
                                count: formatNumber(data.more, locale),
                            })}
                        </p>
                    )}
                </div>
            )}
        </>
    );
}

/** Lịch tháng: hạn của ticket và ngày phát hành của mốc release. Bấm một ngày để xem các việc của ngày đó. */
export default function DashboardCalendar() {
    const t = useT();
    const locale = useLocale();
    const [saved, save] = useStored('dashboard:calendar-mine');
    const mine = saved === true;
    const [day, setDay] = useState(() => iso(new Date()));
    const [month, setMonth] = useState(() => {
        const now = new Date();

        return new Date(now.getFullYear(), now.getMonth(), 1);
    });
    /** Sang tháng khác thì chọn luôn ngày đầu tháng; tháng này thì chọn hôm nay */
    const go = (to: Date) => {
        const now = new Date();
        setMonth(new Date(to.getFullYear(), to.getMonth(), 1));
        setDay(
            to.getFullYear() === now.getFullYear() &&
                to.getMonth() === now.getMonth()
                ? iso(now)
                : iso(new Date(to.getFullYear(), to.getMonth(), 1)),
        );
    };
    const step = (n: number) =>
        go(new Date(month.getFullYear(), month.getMonth() + n, 1));
    const name = month.toLocaleDateString(locale === 'en' ? 'en-US' : 'vi-VN', {
        month: 'long',
        year: 'numeric',
    });

    return (
        <Section
            title={t('dashboard.calendar')}
            help={t('dashboard.about.calendar')}
            test="calendar"
        >
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    variant="neutral"
                    size="icon-sm"
                    aria-label={t('calendar.prev')}
                    data-tip={t('calendar.prev')}
                    onClick={() => step(-1)}
                    data-test="calendar-prev"
                >
                    <ChevronLeft />
                </Button>
                <Button
                    variant="neutral"
                    size="icon-sm"
                    aria-label={t('calendar.next')}
                    data-tip={t('calendar.next')}
                    onClick={() => step(1)}
                    data-test="calendar-next"
                >
                    <ChevronRight />
                </Button>
                <strong aria-live="polite" data-test="calendar-month">
                    {name.charAt(0).toUpperCase() + name.slice(1)}
                </strong>
                <span className="ml-auto flex flex-wrap items-center gap-2">
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => go(new Date())}
                        data-test="calendar-today"
                    >
                        {t('calendar.today')}
                    </Button>
                    <span
                        className="seg"
                        role="group"
                        aria-label={t('dashboard.calendar_scope')}
                    >
                        {[false, true].map((m) => (
                            <button
                                key={String(m)}
                                type="button"
                                aria-pressed={mine === m}
                                onClick={() => save(m)}
                                data-test={`calendar-${m ? 'mine' : 'all'}`}
                            >
                                {t(
                                    m
                                        ? 'dashboard.calendar_mine'
                                        : 'dashboard.calendar_all',
                                )}
                            </button>
                        ))}
                    </span>
                </span>
            </div>
            <MonthGrid
                key={`${iso(month)}-${mine}`}
                month={month}
                mine={mine}
                day={day}
                onPick={setDay}
            />
        </Section>
    );
}
