import {
    Archive,
    Bot,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    ChevronsUp,
    CircleHelp,
    Clock,
    Equal,
    Eye,
    Globe,
    Pencil,
    PencilLine,
    SkipForward,
    Smartphone,
    Webhook,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useT } from '@/lib/i18n';
import type {
    AutomationValue,
    Level,
    Platform,
    RequirementStatus,
    ReviewStatus,
} from '@/types/asset';
import type { NoteLevel, NoteStatus } from '@/types/note';

function Pill({
    tone,
    icon: Icon,
    children,
}: {
    tone: string;
    icon: LucideIcon;
    children: React.ReactNode;
}) {
    return (
        <span className={`pill pill-no-dot ${tone}`}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {children}
        </span>
    );
}

const STATUS: Record<RequirementStatus, [string, LucideIcon]> = {
    active: ['pill-blue', CheckCircle2],
    changed: ['pill-amber', Pencil],
    deprecated: ['pill-red', Archive],
    unverified: ['', CircleHelp],
};

export function RequirementStatusPill({
    status,
}: {
    status: RequirementStatus;
}) {
    const t = useT();
    const [tone, icon] = STATUS[status];

    return (
        <Pill tone={tone} icon={icon}>
            {t(`audit.value.${status}`)}
        </Pill>
    );
}

const REVIEW: Record<ReviewStatus, [string, LucideIcon]> = {
    draft: ['', PencilLine],
    in_review: ['pill-blue', Eye],
    approved: ['pill-green', CheckCircle2],
};

export function ReviewPill({ status }: { status: ReviewStatus }) {
    const t = useT();
    const [tone, icon] = REVIEW[status];

    return (
        <Pill tone={tone} icon={icon}>
            {t(`audit.value.${status}`)}
        </Pill>
    );
}

const NOTE: Record<NoteStatus, [string, LucideIcon]> = {
    open: ['pill-amber', Clock],
    answered: ['pill-green', CheckCircle2],
    skipped: ['', SkipForward],
};

/** Trạng thái của điểm chưa rõ (AMB) */
export function NoteStatusPill({ status }: { status: NoteStatus }) {
    const t = useT();
    const [tone, icon] = NOTE[status];

    return (
        <Pill tone={tone} icon={icon}>
            {t(`audit.value.${status}`)}
        </Pill>
    );
}

/** Màu chấm theo ký hiệu trong tài liệu: 🔴 🟠 🟡 🟢 */
const NOTE_LEVEL: Record<NoteLevel, Level> = {
    high: 'critical',
    elevated: 'high',
    medium: 'medium',
    low: 'low',
};

export function NoteLevelDot({ level }: { level: NoteLevel | null }) {
    const t = useT();

    return level ? (
        <span className={`prio prio-${NOTE_LEVEL[level]}`}>
            {t(`notes.level.${level}`)}
        </span>
    ) : (
        <span className="text-[var(--muted)]">-</span>
    );
}

export function DeprecatedPill() {
    return (
        <Pill tone="pill-red" icon={Archive}>
            Deprecated
        </Pill>
    );
}

/** Priority, Risk Level: chấm màu kèm chữ, giữ tiếng Anh như file của repo skills */
export function LevelDot({ level }: { level: Level | null }) {
    const t = useT();

    return level ? (
        <span className={`prio prio-${level}`}>
            {t(`assets.level.${level}`)}
        </span>
    ) : (
        <span className="text-[var(--muted)]">-</span>
    );
}

const PRIORITY: Record<Level, [string, LucideIcon]> = {
    critical: ['var(--fail)', ChevronsUp],
    high: ['var(--fail)', ChevronUp],
    medium: ['var(--block)', Equal],
    low: ['var(--blue-ink)', ChevronDown],
};

/** Priority chỉ bằng icon (thẻ Kanban, menu): hình khác nhau từng mức, không chỉ khác màu */
export function PriorityIcon({ level }: { level: Level }) {
    const [color, Icon] = PRIORITY[level];

    return (
        <Icon
            className="size-4 shrink-0"
            style={{ color }}
            aria-hidden="true"
        />
    );
}

/** Chấm màu cho ô chọn độ ưu tiên */
export function levelIcon(level: Level) {
    return <span className={`prio prio-${level}`} aria-hidden="true" />;
}

const PLATFORM: Record<Platform, LucideIcon> = {
    web: Globe,
    mobile: Smartphone,
    api: Webhook,
};

/** Icon cho ô chọn nền tảng */
export function platformIcon(platform: string) {
    const Icon = PLATFORM[platform as Platform];

    return (
        <Icon
            className="size-4 shrink-0 text-[var(--muted)]"
            aria-hidden="true"
        />
    );
}

export function PlatformLabel({ platform }: { platform: Platform }) {
    const t = useT();
    const Icon = PLATFORM[platform];

    return (
        <span className="inline-flex items-center gap-2 whitespace-nowrap">
            <Icon
                className="size-4 shrink-0 text-[var(--muted)]"
                aria-hidden="true"
            />
            {t(`assets.platform.${platform}`)}
        </span>
    );
}

export function AutomationLabel({ value }: { value: AutomationValue | null }) {
    const t = useT();

    return value ? (
        <span className="inline-flex items-center gap-2 whitespace-nowrap">
            {value !== 'no' && (
                <Bot
                    className="size-4 shrink-0 text-[var(--muted)]"
                    aria-hidden="true"
                />
            )}
            {t(`assets.automation.${value}`)}
        </span>
    ) : (
        <span className="text-[var(--muted)]">-</span>
    );
}

export function Tags({ tags }: { tags: string[] }) {
    return tags.length ? (
        <span className="flex flex-wrap gap-1">
            {tags.map((tag) => (
                <span key={tag} className="tag">
                    {tag}
                </span>
            ))}
        </span>
    ) : (
        <span className="text-[var(--muted)]">-</span>
    );
}
