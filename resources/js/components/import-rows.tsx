import {
    ArrowRight,
    CircleSlash,
    Clock,
    Pencil,
    Plus,
    Trash2,
    Undo2,
} from 'lucide-react';
import HScroll from '@/components/h-scroll';
import { tableWidth } from '@/lib/utils';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ImportResult, ImportStats } from '@/types/import';

/** Màu + icon của kết quả từng dòng (rule giao-dien: đỏ = bị chặn, vàng cam = nội dung đổi, xanh lá = mới) */
const RESULT: Record<ImportResult, [pill: string, icon: LucideIcon | null]> = {
    created: ['pill-green', Plus],
    updated: ['pill-amber', Pencil],
    unchanged: ['', null],
    blocked: ['pill-red', CircleSlash],
    reverted: ['pill-blue', Undo2],
    revert_skipped: ['pill-amber', CircleSlash],
    pending: ['pill-amber', Clock],
    rejected: ['pill-red', CircleSlash],
    deleted: ['pill-red', Trash2],
};

export function ResultPill({
    result,
    count,
}: {
    result: ImportResult;
    count?: number;
}) {
    const t = useT();
    const locale = useLocale();
    const [pill, Icon] = RESULT[result] ?? ['', null];

    return (
        <span className={`pill pill-no-dot ${pill}`}>
            {Icon && <Icon className="size-4 shrink-0" aria-hidden="true" />}
            {t(`imports.result.${result}`)}
            {count !== undefined && ` ${formatNumber(count, locale)}`}
        </span>
    );
}

/** Các con số khác 0 của một file hoặc một lô */
export function StatPills({ stats }: { stats: ImportStats }) {
    return (
        <span className="flex flex-wrap gap-2">
            {(
                [
                    'created',
                    'updated',
                    'unchanged',
                    'deleted',
                    'blocked',
                ] as const
            )
                .filter((k) => (stats[k] ?? 0) > 0)
                .map((k) => (
                    <ResultPill key={k} result={k} count={stats[k]} />
                ))}
        </span>
    );
}

/** Chip lọc theo kết quả, kèm số lượng */
export function ResultFilter({
    counts,
    value,
    onChange,
}: {
    counts: Partial<Record<ImportResult, number>>;
    value: ImportResult | null;
    onChange: (value: ImportResult | null) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const present = (Object.keys(RESULT) as ImportResult[]).filter(
        (r) => (counts[r] ?? 0) > 0,
    );
    const total = present.reduce((n, r) => n + (counts[r] ?? 0), 0);

    return (
        <div
            className="flex flex-wrap gap-2"
            role="group"
            aria-label={t('imports.filter')}
        >
            <button
                type="button"
                className="chip"
                aria-pressed={value === null}
                onClick={() => onChange(null)}
            >
                {t('audit.all')} {formatNumber(total, locale)}
            </button>
            {present.map((r) => (
                <button
                    key={r}
                    type="button"
                    className="chip"
                    data-test={`filter-${r}`}
                    aria-pressed={value === r}
                    onClick={() => onChange(value === r ? null : r)}
                >
                    {t(`imports.result.${r}`)}{' '}
                    {formatNumber(counts[r] ?? 0, locale)}
                </button>
            ))}
        </div>
    );
}

export type RowView = {
    key: string;
    line: number;
    type: string;
    title?: string;
    result: ImportResult;
    message: string | null;
    changed?: string[];
    warnings?: string[];
    versions?: [before: number | null, after: number | null];
};

/** Số dòng vẽ mỗi lượt: file vài trăm dòng vẫn mở ngay */
const PAGE = 100;

export default function ImportRows({ rows }: { rows: RowView[] }) {
    const t = useT();
    const locale = useLocale();
    const [limit, setLimit] = useState(PAGE);
    const field = (name: string) => {
        const key = `audit.field.${name}`;
        const text = t(key);

        return text === key ? name : text;
    };

    return (
        <div className="grid gap-3">
            <HScroll className="table-wrap">
                <table className="table" style={{ minWidth: tableWidth(760) }}>
                    <thead>
                        <tr>
                            <th scope="col">{t('imports.line')}</th>
                            <th scope="col">{t('imports.item')}</th>
                            <th scope="col">{t('imports.result')}</th>
                            <th scope="col">{t('imports.note')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.slice(0, limit).map((row, i) => (
                            <tr key={`${row.key}-${row.line}-${i}`}>
                                <td className="text-[var(--muted)]">
                                    {row.line}
                                </td>
                                <td>
                                    <span className="flex flex-wrap items-center gap-2">
                                        <span className="code-chip">
                                            {row.key || '-'}
                                        </span>
                                        <span className="text-[var(--muted)]">
                                            {t(`imports.type.${row.type}`)}
                                        </span>
                                    </span>
                                    {row.title && (
                                        <span className="mt-1 block break-words">
                                            {row.title}
                                        </span>
                                    )}
                                </td>
                                <td>
                                    <ResultPill result={row.result} />
                                </td>
                                <td>
                                    <span className="grid gap-1">
                                        {row.message && (
                                            <span
                                                className={
                                                    row.result === 'blocked'
                                                        ? 'text-[var(--fail)]'
                                                        : undefined
                                                }
                                            >
                                                <CodeText text={row.message} />
                                            </span>
                                        )}
                                        {row.changed &&
                                            row.changed.length > 0 && (
                                                <span>
                                                    {t('imports.changed', {
                                                        fields: row.changed
                                                            .map(field)
                                                            .join(', '),
                                                    })}
                                                </span>
                                            )}
                                        {row.warnings?.map((w) => (
                                            <span
                                                key={w}
                                                className="text-[var(--block)]"
                                            >
                                                {w}
                                            </span>
                                        ))}
                                        {row.versions?.[1] && (
                                            <span className="text-[var(--muted)]">
                                                {t('audit.field.version')}{' '}
                                                {row.versions[0] && (
                                                    <>
                                                        {row.versions[0]}
                                                        <ArrowRight
                                                            className="mx-1 inline size-4"
                                                            aria-label="→"
                                                        />
                                                    </>
                                                )}
                                                {row.versions[1]}
                                            </span>
                                        )}
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </HScroll>
            {rows.length > limit && (
                <Button
                    variant="outline"
                    size="sm"
                    className="justify-self-center"
                    onClick={() => setLimit((n) => n + PAGE)}
                >
                    {t('imports.show_more', {
                        count: formatNumber(
                            Math.min(PAGE, rows.length - limit),
                            locale,
                        ),
                    })}
                </Button>
            )}
        </div>
    );
}
