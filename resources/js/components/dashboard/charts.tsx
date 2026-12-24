import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { Section } from '@/components/dashboard/section';
import LoadState from '@/components/load-state';
import NumberLink from '@/components/number-link';
import { Combobox } from '@/components/ui/combobox';
import { useJson } from '@/hooks/use-json';
import { useScrollEnd } from '@/hooks/use-scroll-end';
import { useStored } from '@/hooks/use-stored';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { percent } from '@/lib/percent';
import type { RunStats } from '@/types/run';

type HistoryRun = {
    key: string;
    name: string | null;
    date: string | null;
    stats: RunStats;
};
type History = { project: string; name: string; runs: HistoryRun[] }[];

/** Thứ tự từ đỉnh cột xuống: Fail trên cùng, ngay dưới con số của nó; chưa chạy nằm đáy */
const PARTS = ['fail', 'blocked', 'pass', 'skipped', 'untested'] as const;
const HEIGHT = 150;

/** Pass / (Pass + Fail + Blocked) như mọi trang */
const rateOf = (s: RunStats): number | null =>
    s.pass + s.fail + s.blocked === 0
        ? null
        : percent(s.pass, s.pass + s.fail + s.blocked);

/**
 * Khung chung của các biểu đồ lần chạy: tải số liệu, chọn dự án khi có từ hai dự án trở lên. Mỗi biểu đồ chỉ một dự án:
 * trộn lần chạy của nhiều dự án vào một trục thì không so được gì.
 */
function RunWidget({
    title,
    help,
    test,
    children,
}: {
    title: string;
    help: string;
    test: string;
    children: (runs: HistoryRun[], project: string) => ReactNode;
}) {
    const t = useT();
    const { data, failed, retry } = useJson<History>('/dashboard/runs');
    const [saved, save] = useStored(`dashboard:${test}`);
    const current = data?.find((p) => p.project === saved) ?? data?.[0];

    return (
        <Section
            title={title}
            help={help}
            test={test}
            end={
                data &&
                data.length > 1 && (
                    <Combobox
                        id={`${test}-project`}
                        label={`${t('audit.field.project')}: ${current?.name ?? ''}`}
                        // chỉ ghi mã: tên dự án dài sẽ xuống dòng, đẩy lệch tiêu đề (người dùng báo 25-12-2026)
                        className="btn btn-sm"
                        trigger={
                            <>
                                {current?.project}
                                <ChevronDown aria-hidden="true" />
                            </>
                        }
                        value={current?.project ?? ''}
                        options={data.map((p) => ({
                            value: p.project,
                            label: `${p.project} · ${p.name}`,
                        }))}
                        onChange={save}
                    />
                )
            }
        >
            {!data ? (
                <LoadState
                    failed={failed}
                    error={t('dashboard.load_error')}
                    onRetry={retry}
                />
            ) : !current ? (
                <div className="empty">{t('runs.empty')}</div>
            ) : (
                children(current.runs, current.project)
            )}
        </Section>
    );
}

/** Phải cuộn ngang thì hiện lần chạy mới nhất trước */
function Scroller({ count, children }: { count: number; children: ReactNode }) {
    const frame = useScrollEnd<HTMLDivElement>(count);

    return (
        <div ref={frame} className="overflow-x-auto pb-2">
            {children}
        </div>
    );
}

const shortKey = (key: string) => key.split('-').pop();

/** Mỗi lần chạy một cột chồng theo kết quả. Bấm cột mở lần chạy, bấm số trên đầu mở các test case Fail. */
export function RunResults() {
    const t = useT();
    const locale = useLocale();
    const n = (value: number) => formatNumber(value, locale);

    return (
        <RunWidget
            title={t('dashboard.run_results')}
            help={t('dashboard.run_results_help')}
            test="run-results"
        >
            {(runs, project) => {
                const top = Math.max(1, ...runs.map((r) => r.stats.total));
                const used = PARTS.filter((p) =>
                    runs.some((r) => r.stats[p] > 0),
                );

                return (
                    <figure className="m-0 grid min-w-0 gap-4">
                        <figcaption className="flex flex-wrap gap-x-5 gap-y-1">
                            {used.map((p) => (
                                <span
                                    key={p}
                                    className="inline-flex items-center gap-2"
                                >
                                    <span
                                        className={`month-key is-${p}`}
                                        aria-hidden
                                    />
                                    {t(`runs.outcome.${p}`)}
                                </span>
                            ))}
                        </figcaption>
                        <Scroller count={runs.length}>
                            <ol className="run-chart is-wide">
                                {runs.map((r) => {
                                    const url = `/projects/${project}/run/${r.key}`;
                                    const tip = `${r.key} · ${r.name ?? ''}${r.date ? ` · ${formatDate(r.date, locale)}` : ''}\n${used.map((p) => `${t(`runs.outcome.${p}`)}: ${n(r.stats[p])}`).join(' · ')}`;

                                    return (
                                        <li key={r.key}>
                                            <span className="run-chart__plot">
                                                <NumberLink
                                                    href={
                                                        r.stats.fail > 0
                                                            ? `${url}?show=fail`
                                                            : null
                                                    }
                                                >
                                                    <span className="sr-only">
                                                        {t('runs.outcome.fail')}
                                                        :{' '}
                                                    </span>
                                                    <span
                                                        // số 0 đứng trên cột xanh dễ đọc nhầm là lần chạy trống
                                                        className={
                                                            r.stats.fail === 0
                                                                ? 'sr-only'
                                                                : undefined
                                                        }
                                                    >
                                                        {n(r.stats.fail)}
                                                    </span>
                                                </NumberLink>
                                                <Link
                                                    href={url}
                                                    className="run-chart__col"
                                                    data-tip={tip}
                                                    aria-label={tip}
                                                >
                                                    {used
                                                        .filter(
                                                            (p) =>
                                                                r.stats[p] > 0,
                                                        )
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
                                                {shortKey(r.key)}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ol>
                        </Scroller>
                    </figure>
                );
            }}
        </RunWidget>
    );
}

/** Đường tỉ lệ Pass qua các lần chạy, trục cố định 0 đến 100%. Bấm một điểm mở lần chạy đó. */
export function PassTrend() {
    const t = useT();
    const locale = useLocale();

    return (
        <RunWidget
            title={t('dashboard.pass_trend')}
            help={t('dashboard.pass_trend_help')}
            test="pass-trend"
        >
            {(all, project) => {
                const runs = all.flatMap((r) => {
                    const rate = rateOf(r.stats);

                    return rate === null ? [] : [{ ...r, rate }];
                });

                if (runs.length === 0) {
                    return (
                        <div className="empty">
                            {t('dashboard.pass_trend_none')}
                        </div>
                    );
                }

                const rates = runs.map((r) => r.rate);
                // ghi số ở điểm mới nhất, cao nhất, thấp nhất; các điểm khác rê chuột hoặc chạm để xem
                const named = new Set([
                    runs.length - 1,
                    rates.lastIndexOf(Math.max(...rates)),
                    rates.lastIndexOf(Math.min(...rates)),
                ]);
                const x = (i: number) => ((i + 0.5) / runs.length) * 100;

                return (
                    <Scroller count={runs.length}>
                        <div className="line-chart">
                            <div className="line-chart__plot">
                                {[100, 50, 0].map((v) => (
                                    <span
                                        key={v}
                                        className="line-chart__grid"
                                        style={{ bottom: `${v}%` }}
                                    >
                                        {v}%
                                    </span>
                                ))}
                                <div className="line-chart__area">
                                    <svg
                                        viewBox="0 0 100 100"
                                        preserveAspectRatio="none"
                                        aria-hidden="true"
                                    >
                                        <polyline
                                            points={runs
                                                .map(
                                                    (r, i) =>
                                                        `${x(i)},${100 - r.rate}`,
                                                )
                                                .join(' ')}
                                        />
                                    </svg>
                                    {runs.map((r, i) => {
                                        const tip = `${r.key} · ${r.name ?? ''}${r.date ? ` · ${formatDate(r.date, locale)}` : ''}\n${t('dashboard.pass_percent', { percent: r.rate })}`;

                                        return (
                                            <Link
                                                key={r.key}
                                                href={`/projects/${project}/run/${r.key}`}
                                                className="line-chart__dot"
                                                style={{
                                                    left: `${x(i)}%`,
                                                    bottom: `${r.rate}%`,
                                                }}
                                                data-tip={tip}
                                                aria-label={tip}
                                            >
                                                {named.has(i) && (
                                                    <span
                                                        // sát đỉnh thì ghi bên dưới, để không ra ngoài khung
                                                        data-below={
                                                            r.rate > 85 ||
                                                            undefined
                                                        }
                                                    >
                                                        {r.rate}%
                                                    </span>
                                                )}
                                            </Link>
                                        );
                                    })}
                                </div>
                            </div>
                            <ol className="line-chart__names">
                                {runs.map((r) => (
                                    <li key={r.key}>{shortKey(r.key)}</li>
                                ))}
                            </ol>
                        </div>
                    </Scroller>
                );
            }}
        </RunWidget>
    );
}
