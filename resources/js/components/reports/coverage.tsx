import {
    Bot,
    CircleSlash,
    CircleX,
    ClipboardList,
    Hand,
    SkipForward,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import NumberLink from '@/components/number-link';
import { useT } from '@/lib/i18n';
import { COVERAGES } from '@/types/report';
import type { Coverage } from '@/types/report';

/** Mức độ phủ của một requirement; ký hiệu trong repo skills: 🔴 🟠 🟡 🟣 ✅ ⏭️ */
const COVERAGE: Record<
    Coverage,
    [pill: string, bar: string, icon: LucideIcon]
> = {
    none: ['pill-red', 'cov-none', CircleX],
    checklist: ['pill-orange', 'cov-checklist', ClipboardList],
    manual: ['pill-amber', 'cov-manual', Hand],
    partial: ['pill-purple', 'cov-partial', Bot],
    automated: ['pill-green', 'cov-automated', Bot],
    excluded: ['', 'cov-excluded', SkipForward],
};

export function CoveragePill({
    coverage,
    count,
}: {
    coverage: Coverage;
    count?: number;
}) {
    const t = useT();
    const [tone, , Icon] = COVERAGE[coverage];

    return (
        <span className={`pill pill-no-dot whitespace-nowrap ${tone}`}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {count !== undefined && `${count} `}
            {t(`reports.level.${coverage}`)}
        </span>
    );
}

/** Thanh phân bổ requirement theo mức độ phủ; số và chữ ở CoverageLegend */
export function CoverageBar({ counts }: { counts: Record<Coverage, number> }) {
    const t = useT();
    const parts = COVERAGES.filter((c) => counts[c] > 0);
    const total = parts.reduce((sum, c) => sum + counts[c], 0);

    return (
        <span
            className="progress result-bar"
            role="img"
            aria-label={
                parts
                    .map((c) => `${counts[c]} ${t(`reports.level.${c}`)}`)
                    .join(', ') || '0'
            }
        >
            {parts.map((c) => (
                <span
                    key={c}
                    className={COVERAGE[c][1]}
                    style={{ width: `${(counts[c] / total) * 100}%` }}
                />
            ))}
        </span>
    );
}

export function CoverageLegend({
    counts,
    href,
}: {
    counts: Record<Coverage, number>;
    href?: (coverage: Coverage) => string;
}) {
    const parts = COVERAGES.filter((c) => counts[c] > 0);

    return parts.length === 0 ? (
        <span className="inline-flex items-center gap-2 text-[var(--muted)]">
            <CircleSlash className="size-4 shrink-0" aria-hidden="true" />0
        </span>
    ) : (
        <span className="flex flex-wrap gap-2">
            {parts.map((c) => (
                <NumberLink key={c} href={href?.(c)}>
                    <CoveragePill coverage={c} count={counts[c]} />
                </NumberLink>
            ))}
        </span>
    );
}
