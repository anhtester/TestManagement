import {
    CalendarClock,
    CheckCircle2,
    CircleCheck,
    CircleDashed,
    CircleX,
    Flag,
    Hourglass,
    ShieldCheck,
    TriangleAlert,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useT } from '@/lib/i18n';
import type {
    CriterionStatus,
    MilestoneStatus,
    Recommendation,
} from '@/types/plan';

function Pill({
    tone,
    icon: Icon,
    text,
}: {
    tone: string;
    icon: LucideIcon;
    text: string;
}) {
    return (
        <span className={`pill pill-no-dot whitespace-nowrap ${tone}`}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {text}
        </span>
    );
}

const STATUS: Record<MilestoneStatus, [string, LucideIcon]> = {
    planned: ['', CalendarClock],
    active: ['pill-blue', Flag],
    done: ['pill-green', CheckCircle2],
};

export function MilestoneStatusPill({ status }: { status: MilestoneStatus }) {
    const [tone, icon] = STATUS[status];

    return (
        <Pill tone={tone} icon={icon} text={useT()(`plans.status.${status}`)} />
    );
}

export const RECOMMENDATION: Record<
    Recommendation,
    [pill: string, callout: string, icon: LucideIcon]
> = {
    go: ['pill-green', 'callout-green', CircleCheck],
    conditional: ['pill-amber', 'callout-amber', TriangleAlert],
    no_go: ['pill-red', 'callout-red', CircleX],
    no_data: ['', 'callout-blue', CircleDashed],
};

export function RecommendationPill({ value }: { value: Recommendation }) {
    const [tone, , icon] = RECOMMENDATION[value];

    return (
        <Pill
            tone={tone}
            icon={icon}
            text={useT()(`plans.recommend.${value}`)}
        />
    );
}

const CRITERION: Record<CriterionStatus, [string, LucideIcon]> = {
    met: ['pill-green', CircleCheck],
    unmet: ['pill-red', CircleX],
    not_met: ['pill-red', CircleX],
    waived: ['pill-amber', ShieldCheck],
    pending: ['', Hourglass],
    no_data: ['', CircleDashed],
};

export function CriterionPill({ status }: { status: CriterionStatus }) {
    const [tone, icon] = CRITERION[status];

    return (
        <Pill
            tone={tone}
            icon={icon}
            text={useT()(`plans.criterion_status.${status}`)}
        />
    );
}
