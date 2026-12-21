import {
    Ban,
    Bookmark,
    Bug,
    CalendarClock,
    CheckCircle2,
    Circle,
    CirclePlay,
    Eye,
    FlaskConical,
    ListTree,
    SquareCheck,
    Zap,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { CSSProperties } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { pillColors } from '@/lib/color';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import type {
    Card,
    LabelColor,
    Person,
    TicketStatus,
    TicketType,
} from '@/types/ticket';

/** Mỗi loại một màu cố định; Bug luôn đỏ (người dùng yêu cầu 22-12-2026) */
const TYPE: Record<
    TicketType,
    [tone: string, color: string, Icon: LucideIcon]
> = {
    epic: ['pill-purple', 'var(--purple-ink)', Zap],
    story: ['pill-teal', 'var(--teal-ink)', Bookmark],
    task: ['pill-blue', 'var(--blue-ink)', SquareCheck],
    subtask: ['pill-indigo', 'var(--indigo-ink)', ListTree],
    bug: ['pill-red', 'var(--fail)', Bug],
};

/** Nhãn màu có chữ: loại của ticket đang nói tới */
export function TypePill({ type }: { type: TicketType }) {
    const t = useT();
    const [tone, , Icon] = TYPE[type];

    return (
        <span
            className={`pill pill-no-dot flex-none ${tone}`}
            data-test={`type-${type}`}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`tickets.type.${type}`)}
        </span>
    );
}

/** Chỉ icon màu: ticket cha, tiêu đề nhóm Epic */
export function TypeIcon({ type }: { type: TicketType }) {
    const t = useT();
    const [, color, Icon] = TYPE[type];

    return (
        <span className="inline-flex items-center gap-2 whitespace-nowrap">
            <Icon
                className="size-4 shrink-0"
                style={{ color }}
                aria-hidden="true"
            />
            <span className="sr-only">{t(`tickets.type.${type}`)}</span>
        </span>
    );
}

export const STATUS: Record<TicketStatus, [tone: string, icon: LucideIcon]> = {
    todo: ['', Circle],
    in_progress: ['pill-blue', CirclePlay],
    in_review: ['pill-purple', Eye],
    testing: ['pill-amber', FlaskConical],
    done: ['pill-teal', CheckCircle2],
    blocked: ['pill-red', Ban],
};

export function TicketStatusPill({ status }: { status: TicketStatus }) {
    const t = useT();
    const [tone, Icon] = STATUS[status];

    return (
        <span className={`pill pill-no-dot ${tone}`}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`tickets.status.${status}`)}
        </span>
    );
}

export function LabelPill({
    name,
    color,
}: {
    name: string;
    color: LabelColor;
}) {
    return color.startsWith('#') ? (
        <span
            className="pill pill-no-dot pill-custom"
            style={pillColors(color) as CSSProperties}
        >
            {name}
        </span>
    ) : (
        <span className={`pill pill-no-dot pill-${color}`}>{name}</span>
    );
}

/** yyyy-mm-dd theo giờ máy người xem */
function today(): string {
    const d = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

/** Hạn; quá hạn mà chưa xong thì đỏ kèm chữ */
export function DueDate({ card }: { card: Pick<Card, 'due_date' | 'status'> }) {
    const t = useT();
    const locale = useLocale();

    if (!card.due_date) {
        return null;
    }

    const late = card.status !== 'done' && card.due_date < today();

    return (
        <span
            className={`inline-flex items-center gap-1.5 ${late ? 'font-semibold text-[var(--fail)]' : 'text-[var(--muted)]'}`}
        >
            <CalendarClock className="size-4 shrink-0" aria-hidden="true" />
            <span>
                {late && `${t('tickets.overdue')} `}
                {formatDate(card.due_date, locale)}
            </span>
        </span>
    );
}

export function PersonLabel({ person }: { person: Person | null }) {
    const t = useT();
    const initials = useInitials();

    return person ? (
        <span className="inline-flex min-w-0 items-center gap-2">
            <Avatar className="size-7 flex-none overflow-hidden rounded-full">
                {person.avatar && <AvatarImage src={person.avatar} alt="" />}
                <AvatarFallback className="rounded-full bg-[var(--accent-bg)] text-[length:min(var(--fs-body),16px)] leading-none font-semibold text-[var(--accent)]">
                    {initials(person.name).slice(0, 1)}
                </AvatarFallback>
            </Avatar>
            <span className="min-w-0 break-words">{person.name}</span>
        </span>
    ) : (
        <span className="text-[var(--muted)]">{t('tickets.unassigned')}</span>
    );
}
