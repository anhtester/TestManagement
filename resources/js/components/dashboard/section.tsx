import type { ReactNode } from 'react';
import NumberLink from '@/components/number-link';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { percent } from '@/lib/percent';

/** Khung của một widget trên trang Tổng quan */
export function Section({
    title,
    help,
    end,
    test,
    tour,
    children,
}: {
    title: string;
    help?: string;
    end?: ReactNode;
    test: string;
    tour?: string;
    children: ReactNode;
}) {
    return (
        <section
            className="card grid min-w-0 content-start gap-5"
            data-test={test}
            data-tour={tour}
        >
            <header className="grid gap-1">
                <span className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <h3>{title}</h3>
                    {end}
                </span>
                {help && <p className="muted">{help}</p>}
            </header>
            {children}
        </section>
    );
}

/** Một dòng có thanh: dùng cho các widget so sánh vài con số cùng loại */
export function BarRow({
    label,
    share,
    children,
}: {
    label: ReactNode;
    /** Độ dài thanh, phần trăm */
    share: number;
    children: ReactNode;
}) {
    return (
        <li>
            <span className="min-w-0 [overflow-wrap:anywhere]">{label}</span>
            <span aria-hidden="true">
                {share > 0 && (
                    <span
                        className="num-rows__bar block"
                        style={{ width: `${share}%` }}
                    />
                )}
            </span>
            {children}
        </li>
    );
}

/** Tỉ lệ của từng dự án: phần đã có trên tổng, bấm mở danh sách phần đã có */
export function Shares({
    title,
    help,
    test,
    empty,
    rows,
}: {
    title: string;
    help: string;
    test: string;
    empty: string;
    rows: {
        code: string;
        name: string;
        part: number;
        total: number;
        href: string;
    }[];
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <Section title={title} help={help} test={test}>
            {rows.length === 0 ? (
                <div className="empty">{empty}</div>
            ) : (
                <ul className="num-rows is-bars">
                    {rows.map((r) => (
                        <BarRow
                            key={r.code}
                            label={
                                <span className="code-chip code-chip--wrap">
                                    {r.code}
                                </span>
                            }
                            share={percent(r.part, r.total)}
                        >
                            <NumberLink
                                href={r.part > 0 ? r.href : null}
                                className="num-rows__value"
                                test={`${test}-${r.code}`}
                            >
                                <span className="sr-only">{r.name}: </span>
                                {t('dashboard.share', {
                                    part: formatNumber(r.part, locale),
                                    total: formatNumber(r.total, locale),
                                    percent: percent(r.part, r.total),
                                })}
                            </NumberLink>
                        </BarRow>
                    ))}
                </ul>
            )}
        </Section>
    );
}
