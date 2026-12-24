import { Link } from '@inertiajs/react';
import { ChartPie } from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import NumberLink from '@/components/number-link';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { AutomationStats } from '@/types/automation';

export type ChartRun = {
    key: string;
    name: string;
    started_at: string;
    has_report: boolean;
    stats: AutomationStats;
};

/** Thứ tự từ đáy cột lên: Fail nằm trên cùng, ngay dưới con số của nó */
const PARTS = ['pass', 'skipped', 'fail'] as const;
const HEIGHT = 150;

/**
 * Mỗi lần chạy một cột chồng Pass, Skipped, Fail; cũ bên trái, mới bên phải. Trên đầu cột là số Fail.
 * Bấm cột mở lần chạy, bấm số mở các test fail, bấm biểu tượng mở report Allure của đúng lần đó.
 */
export default function RunChart({
    runs,
    base,
}: {
    runs: ChartRun[];
    /** Địa chỉ trang Automation của dự án */
    base: string;
}) {
    const t = useT();
    const locale = useLocale();
    const n = (value: number) => formatNumber(value, locale);
    const top = Math.max(1, ...runs.map((r) => r.stats.total));
    const reports = runs.some((r) => r.has_report);
    const frame = useRef<HTMLDivElement>(null);

    // phải cuộn ngang thì hiện lần chạy mới nhất trước
    useLayoutEffect(() => {
        if (frame.current) {
            frame.current.scrollLeft = frame.current.scrollWidth;
        }
    }, [runs]);

    return (
        <figure className="m-0 grid min-w-0 gap-4">
            <figcaption className="flex flex-wrap gap-x-5 gap-y-1">
                {PARTS.toReversed().map((p) => (
                    <span key={p} className="inline-flex items-center gap-2">
                        <span className={`month-key is-${p}`} aria-hidden />
                        {t(`runs.outcome.${p}`)}
                    </span>
                ))}
            </figcaption>
            <div ref={frame} className="overflow-x-auto pb-2">
                <ol className="run-chart" data-test="run-chart">
                    {runs.map((r) => {
                        const tip = `${r.key} · ${formatDateTime(r.started_at, locale)}\n${PARTS.toReversed()
                            .map(
                                (p) =>
                                    `${t(`runs.outcome.${p}`)}: ${n(r.stats[p])}`,
                            )
                            .join(' · ')}`;

                        return (
                            <li key={r.key}>
                                <span className="run-chart__plot">
                                    <NumberLink
                                        href={
                                            r.stats.fail > 0
                                                ? `${base}/${r.key}?show=fail`
                                                : null
                                        }
                                    >
                                        <span className="sr-only">
                                            {t('runs.outcome.fail')}:{' '}
                                        </span>
                                        {n(r.stats.fail)}
                                    </NumberLink>
                                    <Link
                                        href={`${base}/${r.key}`}
                                        className="run-chart__col"
                                        data-tip={tip}
                                        aria-label={tip}
                                    >
                                        {PARTS.toReversed()
                                            .filter((p) => r.stats[p] > 0)
                                            .map((p) => (
                                                <span
                                                    key={p}
                                                    className={`is-${p}`}
                                                    style={{
                                                        height: `${Math.max(3, Math.round((r.stats[p] / top) * HEIGHT))}px`,
                                                    }}
                                                />
                                            ))}
                                    </Link>
                                </span>
                                <span className="run-chart__name">
                                    {r.key.split('-').pop()}
                                </span>
                                {r.has_report ? (
                                    <Link
                                        href={`${base}/${r.key}/report`}
                                        className="run-chart__report"
                                        data-tip={t('automation.report.open')}
                                        aria-label={`${t('automation.report.open')} ${r.key}`}
                                    >
                                        <ChartPie
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                ) : (
                                    reports && (
                                        <span className="run-chart__report" />
                                    )
                                )}
                            </li>
                        );
                    })}
                </ol>
            </div>
        </figure>
    );
}
