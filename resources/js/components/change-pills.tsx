import {
    Archive,
    CheckCircle2,
    CircleHelp,
    Clock,
    Eye,
    Pencil,
    Plus,
    SkipForward,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useT } from '@/lib/i18n';
import type { CaseAction, ChangeCase, ChangeKind } from '@/types/change';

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

const KIND: Record<ChangeKind, [string, LucideIcon]> = {
    added: ['pill-green', Plus],
    changed: ['pill-amber', Pencil],
    removed: ['pill-red', Trash2],
    unverified: ['', CircleHelp],
};

export function ChangeKindPill({
    kind,
    count,
}: {
    kind: ChangeKind;
    count?: number;
}) {
    const t = useT();
    const [tone, icon] = KIND[kind];

    return (
        <Pill
            tone={tone}
            icon={icon}
            text={`${count === undefined ? '' : `${count} `}${t(`changes.kind.${kind}`)}`}
        />
    );
}

const ACTION: Record<CaseAction, [string, LucideIcon]> = {
    review: ['pill-amber', Eye],
    deprecate: ['pill-red', Archive],
    create: ['pill-green', Plus],
};

export function CaseActionPill({ action }: { action: CaseAction }) {
    const [tone, icon] = ACTION[action];

    return (
        <Pill
            tone={tone}
            icon={icon}
            text={useT()(`changes.action.${action}`)}
        />
    );
}

const STATUS: Record<ChangeCase['status'], [string, LucideIcon]> = {
    open: ['pill-blue', Clock],
    done: ['pill-green', CheckCircle2],
    skipped: ['', SkipForward],
};

export function CaseStatusPill({ status }: { status: ChangeCase['status'] }) {
    const [tone, icon] = STATUS[status];

    return (
        <Pill
            tone={tone}
            icon={icon}
            text={useT()(`changes.status.${status}`)}
        />
    );
}

/** Test case đang bị một change request đánh dấu */
export function NeedsReviewPill() {
    return (
        <Pill
            tone="pill-amber"
            icon={Eye}
            text={useT()('changes.needs_review')}
        />
    );
}
