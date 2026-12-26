import { formatDateTime } from '@/lib/audit';
import { Link } from '@inertiajs/react';
import {
    Bot,
    CalendarClock,
    CircleX,
    Hand,
    Shuffle,
    Unplug,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { OutcomeIcon } from '@/components/runs/pills';
import { useLocale, useT } from '@/lib/i18n';
import type { AutomationKind, AutomationState } from '@/types/automation';
import type { Outcome } from '@/types/run';

const KIND: Record<AutomationKind, [tone: string, icon: LucideIcon]> = {
    automated: ['pill-purple', Bot],
    planned: ['pill-amber', CalendarClock],
    manual: ['', Hand],
};

export function AutomationKindPill({ kind }: { kind: AutomationKind }) {
    const t = useT();
    const [tone, Icon] = KIND[kind];

    return (
        <span className={`pill pill-no-dot ${tone}`}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`automation.kind.${kind}`)}
        </span>
    );
}

export function FlakyPill() {
    const t = useT();

    return (
        <span className="pill pill-no-dot pill-orange">
            <Shuffle className="size-4 shrink-0" aria-hidden="true" />
            {t('automation.flaky')}
        </span>
    );
}

/** Sản phẩm sai (assert không đạt) hay script gãy: hai việc của hai người khác nhau */
export function FailurePill({ type }: { type: 'failed' | 'broken' }) {
    const t = useT();
    const Icon = type === 'broken' ? Unplug : CircleX;

    return (
        <span
            className={`pill pill-no-dot ${type === 'broken' ? 'pill-amber' : 'pill-red'}`}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`automation.failure.${type}`)}
        </span>
    );
}

export type RunCell = {
    key: string;
    href: string;
    /** null: lần đó không chạy test case này */
    result: Outcome | null;
    /** Đạt nhờ chạy lại trong cùng một lần chạy */
    flaky?: boolean;
    at?: string;
};

/** Kết quả của một test case qua các lần chạy; bấm icon nào mở đúng kết quả của lần đó */
export function RunCells({ cells }: { cells: RunCell[] }) {
    const t = useT();
    const locale = useLocale();

    return (
        <span className="run-cells">
            {cells.map(({ key, href, result, flaky, at }) => {
                const tip = [
                    key,
                    at && formatDateTime(at, locale),
                    t(
                        result
                            ? `runs.outcome.${result}`
                            : 'automation.history.not_run',
                    ),
                    flaky && t('automation.flaky'),
                ]
                    .filter(Boolean)
                    .join(' · ');

                return result ? (
                    <Link key={key} href={href} data-tip={tip} aria-label={tip}>
                        {flaky && result === 'pass' ? (
                            <span className="outcome-icon is-flaky">
                                <Shuffle
                                    className="size-5 shrink-0"
                                    aria-hidden="true"
                                />
                            </span>
                        ) : (
                            <OutcomeIcon result={result} />
                        )}
                    </Link>
                ) : (
                    <span key={key} className="is-none" data-tip={tip} />
                );
            })}
        </span>
    );
}

/** Kết quả các lần chạy gần đây, cũ bên trái, mới nhất bên phải */
export function RunHistory({
    state,
    project,
    tcId,
}: {
    state: AutomationState;
    project: string;
    tcId: string;
}) {
    return (
        <RunCells
            cells={state.history.toReversed().map((h) => ({
                key: `${project}-A${h.run}`,
                href: `/projects/${project}/automation/${project}-A${h.run}?q=${tcId}#results`,
                result: h.result,
                flaky: h.flaky,
            }))}
        />
    );
}

/** 75.000 ms → 1:15 */
export function formatDuration(ms: number): string {
    const seconds = Math.round(ms / 1000);

    if (seconds < 1) {
        return `${ms} ms`;
    }

    const parts = [
        Math.floor(seconds / 3600),
        Math.floor((seconds % 3600) / 60),
        seconds % 60,
    ];

    return (parts[0] > 0 ? parts : parts.slice(1))
        .map((n, i) => (i === 0 ? String(n) : String(n).padStart(2, '0')))
        .join(':');
}
