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
import { useT } from '@/lib/i18n';
import type { AutomationKind, AutomationState } from '@/types/automation';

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

/** Kết quả các lần chạy gần đây, cũ bên trái, mới nhất bên phải */
export function RunHistory({ state }: { state: AutomationState }) {
    return (
        <span className="flex w-max items-center gap-0.5">
            {state.history.toReversed().map((h) => (
                <OutcomeIcon key={h.run} result={h.result} />
            ))}
        </span>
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
