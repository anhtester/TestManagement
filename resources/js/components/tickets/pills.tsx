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
import { usePage } from '@inertiajs/react';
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
    StatusCategory,
    StatusInfo,
    TicketStatus,
    TicketStatusDef,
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

/** Icon màu cho ô chọn loại ticket (ComboboxOption.icon); tên đã nằm ngay cạnh */
export function typeIcon(type: TicketType) {
    const [, color, Icon] = TYPE[type];

    return (
        <Icon
            className="size-4 shrink-0"
            style={{ color }}
            aria-hidden="true"
        />
    );
}

/** Icon riêng của 6 cột mặc định; cột tự thêm lấy icon theo nhóm */
const STATUS_ICON: Record<string, LucideIcon> = {
    todo: Circle,
    in_progress: CirclePlay,
    in_review: Eye,
    testing: FlaskConical,
    done: CheckCircle2,
    blocked: Ban,
};
const CATEGORY_ICON: Record<StatusCategory, LucideIcon> = {
    todo: Circle,
    doing: CirclePlay,
    done: CheckCircle2,
};
/** Màu chữ đậm của từng màu có sẵn: viền trên cột Kanban, chấm chọn màu */
export const STATUS_INK: Record<string, string> = {
    gray: 'var(--skip)',
    blue: 'var(--blue-ink)',
    teal: 'var(--teal-ink)',
    green: 'var(--pass)',
    purple: 'var(--purple-ink)',
    indigo: 'var(--indigo-ink)',
    pink: 'var(--pink-ink)',
    orange: 'var(--orange-ink)',
    amber: 'var(--block)',
    red: 'var(--fail)',
};

export type StatusView = {
    key: TicketStatus;
    name: string;
    color: TicketStatusDef['color'];
    category: StatusCategory;
    Icon: LucideIcon;
    /** màu viền, icon của cột */
    ink: string;
};

/** Các cột Kanban của dự án đang xem (trang ticket); trang khác: rỗng */
export function useStatusList(): TicketStatusDef[] {
    return (usePage().props as { statuses?: TicketStatusDef[] }).statuses ?? [];
}

/**
 * Tên, màu, nhóm của một trạng thái: lấy từ bộ trạng thái của dự án (prop statuses của trang ticket),
 * hoặc info server gửi kèm (Tổng quan, lần chạy), không có thì theo bộ mặc định.
 */
export function useStatus() {
    const t = useT();
    const statuses = useStatusList();

    return (key: TicketStatus, info?: StatusInfo | null): StatusView => {
        const def = statuses?.find((s) => s.key === key);
        const color = def?.color ?? info?.color ?? 'gray';
        const category =
            def?.category ??
            info?.category ??
            (key === 'done' ? 'done' : key === 'todo' ? 'todo' : 'doing');

        return {
            key,
            name: def
                ? (def.name ?? t(`tickets.status.${key}`))
                : (info?.name ?? t(`tickets.status.${key}`)),
            color,
            category,
            Icon: STATUS_ICON[key] ?? CATEGORY_ICON[category],
            ink: color.startsWith('#') ? color : STATUS_INK[color],
        };
    };
}

/** Icon màu cho ô chọn trạng thái */
export function statusIcon({ Icon, ink }: StatusView) {
    return (
        <Icon
            className="size-4 shrink-0"
            style={{ color: ink }}
            aria-hidden="true"
        />
    );
}

/** Ticket đã xong theo nhóm của cột */
export function useIsClosed() {
    const status = useStatus();

    return (key: TicketStatus, info?: StatusInfo | null) =>
        status(key, info).category === 'done';
}

export function StatusPill({ view }: { view: StatusView }) {
    const { Icon, color } = view;
    const custom = color.startsWith('#');

    return (
        <span
            className={`pill pill-no-dot ${custom ? 'pill-custom' : color === 'gray' ? '' : `pill-${color}`}`}
            style={custom ? (pillColors(color) as CSSProperties) : undefined}
            data-status={view.key}
        >
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {view.name}
        </span>
    );
}

export function TicketStatusPill({
    status,
    info,
}: {
    status: TicketStatus;
    info?: StatusInfo | null;
}) {
    return <StatusPill view={useStatus()(status, info)} />;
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
export function DueDate({
    card,
}: {
    card: Pick<Card, 'due_date' | 'status'> & {
        status_info?: StatusInfo | null;
    };
}) {
    const t = useT();
    const locale = useLocale();
    const closed = useIsClosed()(card.status, card.status_info);

    if (!card.due_date) {
        return null;
    }

    const late = !closed && card.due_date < today();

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
