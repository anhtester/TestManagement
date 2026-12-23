import { useLayoutEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { TrendReport } from '@/types/report';

const SERIES = ['found', 'closed'] as const;
export type MonthSeries = (typeof SERIES)[number];

/**
 * Cột cặp theo tháng: bug phát hiện và bug đóng. Mỗi cột ghi số ngay trên đầu nên đọc được không cần rê chuột;
 * trình đọc màn hình đọc theo từng tháng.
 */
export default function MonthChart({
    months,
    number,
    wide = false,
}: {
    months: TrendReport['months'];
    /** Con số trên đầu cột, bấm mở danh sách bug của tháng đó */
    number: (series: MonthSeries, month: string, count: number) => ReactNode;
    /** Trải đều hết bề rộng thẻ */
    wide?: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const top = Math.max(1, ...months.flatMap((m) => [m.found, m.closed]));

    const frame = useRef<HTMLDivElement>(null);

    // màn hẹp phải cuộn ngang thì hiện tháng mới nhất trước
    useLayoutEffect(() => {
        if (frame.current) {
            frame.current.scrollLeft = frame.current.scrollWidth;
        }
    }, [months.length]);

    return (
        <figure className="m-0 grid min-w-0 gap-4">
            <figcaption className="flex flex-wrap gap-x-5 gap-y-1">
                {SERIES.map((s) => (
                    <span key={s} className="inline-flex items-center gap-2">
                        <span className={`month-key is-${s}`} aria-hidden />
                        {t(`reports.${s}`)}
                    </span>
                ))}
            </figcaption>
            <div ref={frame} className="overflow-x-auto">
                <ol
                    className={cn('month-chart', wide && 'is-wide')}
                    data-test="month-chart"
                >
                    {months.map((m) => (
                        <li key={m.month}>
                            <span className="month-chart__bars">
                                {SERIES.map((s) => (
                                    <span
                                        key={s}
                                        className="month-chart__slot"
                                        data-tip={`${t(`reports.${s}`)}: ${formatNumber(m[s], locale)}`}
                                    >
                                        <span>
                                            <span className="sr-only">
                                                {t(`reports.${s}`)}:{' '}
                                            </span>
                                            {number(s, m.month, m[s])}
                                        </span>
                                        <span
                                            className={`month-chart__bar is-${s}`}
                                            style={{
                                                height: `${Math.round((m[s] / top) * 150)}px`,
                                            }}
                                        />
                                    </span>
                                ))}
                            </span>
                            <span className="month-chart__name">
                                {/* 2026-08 → 08/2026, giống nhau ở hai ngôn ngữ */}
                                {m.month.split('-').reverse().join('/')}
                            </span>
                        </li>
                    ))}
                </ol>
            </div>
        </figure>
    );
}
