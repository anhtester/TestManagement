import { CircleCheck, CircleDashed } from 'lucide-react';
import NumberLink from '@/components/number-link';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { percent } from '@/lib/percent';
import { METRICS } from '@/types/report';
import type { Metric } from '@/types/report';

/**
 * Bốn chỉ số requirement (đợt 5, theo Squash TM): có test case → đã duyệt → đã chạy → đạt. Mỗi dòng là số requirement đạt
 * chỉ số trên số requirement trong phạm vi. onPick: bấm một dòng để lọc ra các requirement chưa đạt chỉ số đó.
 */
export function MetricList({
    counts,
    total,
    onPick,
    href,
}: {
    counts: Record<Metric, number>;
    total: number;
    onPick?: (metric: Metric) => void;
    /** Các requirement đã đạt chỉ số: đúng con số bên phải */
    href?: (metric: Metric) => string;
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <ul className="progress-list" data-test="metrics">
            {METRICS.map((m) => (
                <li key={m} className="progress-list__row">
                    {onPick ? (
                        <button
                            type="button"
                            className="text-link text-left"
                            data-tip={t('reports.metric_pick', {
                                name: t(`reports.metric.${m}`),
                            })}
                            onClick={() => onPick(m)}
                        >
                            {t(`reports.metric.${m}`)}
                        </button>
                    ) : (
                        <span>{t(`reports.metric.${m}`)}</span>
                    )}
                    <span
                        className="progress"
                        role="img"
                        aria-label={`${percent(counts[m], total)}%`}
                    >
                        <span
                            style={{ width: `${percent(counts[m], total)}%` }}
                        />
                    </span>
                    <NumberLink
                        href={href?.(m)}
                        className="whitespace-nowrap tabular-nums"
                    >
                        {formatNumber(counts[m], locale)} /{' '}
                        {formatNumber(total, locale)} ·{' '}
                        {percent(counts[m], total)}%
                    </NumberLink>
                </li>
            ))}
        </ul>
    );
}

/** Đếm bốn chỉ số cho một nhóm requirement (Story, Epic) ngay trên trình duyệt */
export function countMetrics(
    rows: { coverage: string; metrics: Record<Metric, boolean> }[],
): { counts: Record<Metric, number>; total: number } {
    const scoped = rows.filter((r) => r.coverage !== 'excluded');

    return {
        counts: Object.fromEntries(
            METRICS.map((m) => [m, scoped.filter((r) => r.metrics[m]).length]),
        ) as Record<Metric, number>,
        total: scoped.length,
    };
}

/** Một dòng gọn: "Có test case 5/7 · Đã duyệt 2/7 · …" */
export function MetricLine({
    counts,
    total,
    href,
}: {
    counts: Record<Metric, number>;
    total: number;
    href?: (metric: Metric) => string;
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <span className="flex flex-wrap gap-x-4 gap-y-1 text-[var(--muted)]">
            {METRICS.map((m) => (
                <NumberLink
                    key={m}
                    href={href?.(m)}
                    className="whitespace-nowrap"
                >
                    {t(`reports.metric.${m}`)}{' '}
                    <strong className="font-semibold text-[var(--text)] tabular-nums">
                        {formatNumber(counts[m], locale)}/
                        {formatNumber(total, locale)}
                    </strong>
                </NumberLink>
            ))}
        </span>
    );
}

/** Bốn chỉ số của một requirement: đạt thì dấu tích xanh, chưa thì vòng nét đứt */
export function MetricChecks({
    metrics,
}: {
    metrics: Record<Metric, boolean>;
}) {
    const t = useT();

    return (
        <span className="flex flex-wrap gap-x-4 gap-y-1">
            {METRICS.map((m) => (
                <span
                    key={m}
                    className={`inline-flex items-center gap-1 ${metrics[m] ? 'text-[var(--pass)]' : 'text-[var(--muted)]'}`}
                >
                    {metrics[m] ? (
                        <CircleCheck className="size-4" aria-hidden="true" />
                    ) : (
                        <CircleDashed className="size-4" aria-hidden="true" />
                    )}
                    <span className="sr-only">
                        {t(
                            metrics[m]
                                ? 'reports.metric_yes'
                                : 'reports.metric_no',
                        )}
                    </span>
                    {t(`reports.metric.${m}`)}
                </span>
            ))}
        </span>
    );
}
