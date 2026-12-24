import {
    Ban,
    Bot,
    CheckCircle2,
    Circle,
    CircleAlert,
    CircleCheck,
    CirclePlay,
    CircleX,
    Info,
    OctagonAlert,
    SkipForward,
    TriangleAlert,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import NumberLink from '@/components/number-link';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { OUTCOMES } from '@/types/run';
import type { Outcome, RunStats, Severity } from '@/types/run';

/** Màu kết quả cố định, luôn kèm icon và chữ (rule giao-dien) */
export const OUTCOME: Record<
    Outcome | 'untested',
    [badge: string, icon: LucideIcon]
> = {
    pass: ['badge-pass', CircleCheck],
    fail: ['badge-fail', CircleX],
    blocked: ['badge-block', Ban],
    skipped: ['badge-skip', SkipForward],
    untested: ['badge-none', Circle],
};

export function OutcomeBadge({ result }: { result: Outcome | null }) {
    const t = useT();
    const [badge, Icon] = OUTCOME[result ?? 'untested'];

    return (
        <span className={`badge ${badge}`}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`runs.outcome.${result ?? 'untested'}`)}
        </span>
    );
}

/** Chỉ icon màu, dùng trong danh sách hẹp; chữ dành cho trình đọc màn hình */
export function OutcomeIcon({ result }: { result: Outcome | null }) {
    const t = useT();
    const kind = result ?? 'untested';
    const Icon = OUTCOME[kind][1];

    return (
        <span className={`outcome-icon is-${kind}`}>
            <Icon className="size-5 shrink-0" aria-hidden="true" />
            <span className="sr-only">{t(`runs.outcome.${kind}`)}</span>
        </span>
    );
}

export function RunStatusPill({ status }: { status: 'open' | 'done' }) {
    const t = useT();
    const Icon = status === 'open' ? CirclePlay : CheckCircle2;

    return (
        <span
            className={`pill pill-no-dot ${status === 'open' ? 'pill-blue' : 'pill-green'}`}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`runs.status.${status}`)}
        </span>
    );
}

export function AgentPill({ agent }: { agent: string | null }) {
    const t = useT();

    return (
        <span className="pill pill-no-dot pill-indigo">
            <Bot className="size-4 shrink-0" aria-hidden="true" />
            {t('tickets.by_agent', { agent: agent ?? 'AI' })}
        </span>
    );
}

const SEVERITY: Record<Severity, string> = {
    critical: 'critical',
    major: 'high',
    minor: 'medium',
    trivial: 'low',
};

const SEVERITY_ICON: Record<Severity, [string, LucideIcon]> = {
    critical: ['var(--fail)', OctagonAlert],
    major: ['var(--block)', TriangleAlert],
    minor: ['var(--blue-ink)', CircleAlert],
    trivial: ['var(--muted)', Info],
};

/** Mức ảnh hưởng chỉ bằng icon (thẻ Kanban); tên mức nằm ở tooltip */
export function SeverityIcon({ severity }: { severity: Severity }) {
    const [color, Icon] = SEVERITY_ICON[severity];

    return (
        <Icon
            className="size-4 shrink-0"
            style={{ color }}
            aria-hidden="true"
        />
    );
}

/** Mức ảnh hưởng của bug: chấm màu kèm chữ, giữ tiếng Anh như file của repo skills */
/** Chấm màu cho ô chọn mức độ của bug */
export function severityIcon(severity: Severity) {
    return (
        <span
            className={`prio prio-${SEVERITY[severity]}`}
            aria-hidden="true"
        />
    );
}

export function SeverityDot({ severity }: { severity: Severity | null }) {
    const t = useT();

    return severity ? (
        <span className={`prio prio-${SEVERITY[severity]}`}>
            {t(`bugs.severity.${severity}`)}
        </span>
    ) : (
        <span className="text-[var(--muted)]">—</span>
    );
}

/** Thanh tỉ lệ kết quả; chữ và số ở OutcomeLegend */
export function ResultBar({ stats }: { stats: RunStats }) {
    const t = useT();
    const parts = OUTCOMES.filter((o) => stats[o] > 0);

    return (
        <span
            className="progress result-bar"
            role="img"
            aria-label={
                [
                    ...parts.map(
                        (o) => `${stats[o]} ${t(`runs.outcome.${o}`)}`,
                    ),
                    ...(stats.untested > 0
                        ? [`${stats.untested} ${t('runs.outcome.untested')}`]
                        : []),
                ].join(', ') || '0'
            }
        >
            {parts.map((o) => (
                <span
                    key={o}
                    className={o[0]}
                    style={{ width: `${(stats[o] / stats.total) * 100}%` }}
                />
            ))}
        </span>
    );
}

/** Số lượng từng kết quả, bỏ loại bằng 0 */
export function OutcomeLegend({
    stats,
    href,
}: {
    stats: RunStats;
    /** Danh sách ra đúng số này; không có thì số là chữ thường */
    href?: (outcome: Outcome | 'untested') => string | null;
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <span className="flex flex-wrap gap-x-4 gap-y-1">
            {([...OUTCOMES, 'untested'] as const)
                .filter((o) => stats[o] > 0)
                .map((o) => {
                    const Icon = OUTCOME[o][1];

                    return (
                        <NumberLink
                            key={o}
                            href={href?.(o)}
                            className={`outcome-icon is-${o} gap-1.5 whitespace-nowrap`}
                        >
                            <Icon
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {formatNumber(stats[o], locale)}{' '}
                            {t(`runs.outcome.${o}`)}
                        </NumberLink>
                    );
                })}
        </span>
    );
}
