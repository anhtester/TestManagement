import {
    BellOff,
    BellRing,
    Bot,
    ChartPie,
    CircleAlert,
    CircleCheck,
    CirclePlus,
    CircleX,
    Clock,
    DatabaseBackup,
    Download,
    Eraser,
    FileInput,
    KeyRound,
    LogIn,
    LogOut,
    Mail,
    MailX,
    Link2,
    ListChecks,
    MessageSquare,
    MessagesSquare,
    MonitorCog,
    Paperclip,
    Pencil,
    RotateCcw,
    ShieldAlert,
    Trash2,
    TriangleAlert,
    Unlink,
    UserCheck,
    UserMinus,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { AuditChanges } from '@/lib/audit';
import { useT } from '@/lib/i18n';

export type EventTone = 'danger' | 'warn' | 'good' | 'info' | 'plain';

const PILL: Record<EventTone, string> = {
    danger: 'pill-red',
    warn: 'pill-amber',
    good: 'pill-green',
    info: 'pill-blue',
    plain: '', // .pill gốc đã là xám
};

/**
 * Màu và icon của từng thao tác, để lướt nhật ký là thấy chỗ nguy hiểm (người dùng yêu cầu 21-12-2026):
 * đỏ = mất dữ liệu, mất quyền vào, dấu hiệu tấn công; vàng cam = động tới quyền, mật khẩu, đưa dữ liệu ra ngoài.
 */
const EVENTS: Record<string, [EventTone, LucideIcon]> = {
    deleted: ['danger', Trash2],
    purged: ['danger', Trash2],
    role_deleted: ['danger', Trash2],
    member_removed: ['danger', UserMinus],
    login_failed: ['danger', CircleAlert],
    two_factor_failed: ['danger', CircleAlert],
    two_factor_disabled: ['danger', ShieldAlert],
    user_locked: ['danger', ShieldAlert],
    admin_granted: ['danger', ShieldAlert],

    admin_revoked: ['warn', ShieldAlert],
    member_roles_changed: ['warn', KeyRound],
    permission_changed: ['warn', KeyRound],
    permissions_reset: ['warn', KeyRound],
    role_permissions_changed: ['warn', KeyRound],
    password_changed: ['warn', KeyRound],
    password_reset: ['warn', KeyRound],
    recovery_codes_generated: ['warn', KeyRound],
    recovery_code_used: ['warn', KeyRound],
    exported: ['warn', Download],

    created: ['good', CirclePlus],
    role_created: ['good', CirclePlus],
    member_added: ['good', CirclePlus],
    registered: ['good', CirclePlus],
    login: ['good', LogIn],
    restored: ['good', RotateCcw],
    email_verified: ['good', CircleCheck],
    invitation_accepted: ['good', CircleCheck],
    two_factor_enabled: ['good', CircleCheck],
    user_unlocked: ['good', CircleCheck],

    invited: ['info', Mail],
    batch_applied: ['info', FileInput],
    batch_reverted: ['warn', RotateCcw],
    batch_pending: ['warn', Clock],
    batch_approved: ['good', CircleCheck],
    batch_rejected: ['danger', CircleX],
    token_created: ['good', KeyRound],
    token_trusted: ['warn', ShieldAlert],
    token_untrusted: ['info', ShieldAlert],
    token_revoked: ['danger', KeyRound],
    logout: ['plain', LogOut],

    comment_added: ['info', MessageSquare],
    comment_updated: ['info', Pencil],
    comment_deleted: ['danger', Trash2],
    attachment_added: ['info', Paperclip],
    attachment_removed: ['danger', Trash2],
    link_added: ['info', Link2],
    link_removed: ['warn', Link2],
    test_case_attached: ['info', Link2],
    test_case_detached: ['warn', Link2],
    result_recorded: ['info', ListChecks],
    evidence_added: ['info', Paperclip],
    evidence_removed: ['danger', Trash2],
    run_assigned: ['info', UserCheck],
    run_cases_added: ['good', CirclePlus],
    run_case_removed: ['warn', CircleX],
    bug_confirmed: ['good', CircleCheck],
    bug_retested: ['info', RotateCcw],
    runner_created: ['good', MonitorCog],
    runner_updated: ['info', Pencil],
    runner_token_renewed: ['warn', KeyRound],
    runner_revoked: ['danger', Trash2],
    job_created: ['good', Bot],
    job_started: ['info', Bot],
    job_finished: ['info', Bot],
    job_cancelled: ['warn', CircleX],
    chat_connected: ['good', Link2],
    chat_settings_updated: ['warn', KeyRound],
    chat_disconnected: ['danger', Link2],
    chat_started: ['good', MessagesSquare],
    chat_message_sent: ['info', MessagesSquare],
    chat_closed: ['info', CircleCheck],
    backup_created: ['good', DatabaseBackup],
    backup_downloaded: ['warn', Download],
    backup_deleted: ['danger', Trash2],
    data_cleaned: ['danger', Eraser],
    cleanup_settings_updated: ['warn', Eraser],
    report_added: ['good', ChartPie],
    report_removed: ['danger', Trash2],
    notify_settings_updated: ['warn', BellRing],
    notify_telegram_removed: ['danger', BellOff],
    notify_mail_removed: ['danger', BellOff],
    mail_failed: ['danger', MailX],
    notify_failed: ['danger', BellOff],
    chat_failed: ['danger', TriangleAlert],
    backup_failed: ['danger', TriangleAlert],
    channel_linked: ['warn', BellRing],
    channel_unlinked: ['warn', BellOff],
    environment_added: ['good', CirclePlus],
    environment_removed: ['danger', Trash2],
    sso_linked: ['good', Link2],
    sso_unlinked: ['danger', Unlink],
    sso_signup: ['good', UserCheck],
    sso_settings_updated: ['warn', KeyRound],
    sso_keys_removed: ['danger', KeyRound],
    label_created: ['good', CirclePlus],
    label_deleted: ['danger', Trash2],
    status_created: ['good', CirclePlus],
    status_deleted: ['danger', Trash2],
};

/** Mỗi phân hệ một màu cố định để lướt nhật ký là biết việc thuộc mảng nào */
const GROUP: Record<string, string> = {
    auth: 'pill-purple',
    user: 'pill-indigo',
    member: 'pill-orange',
    role: 'pill-amber',
    project: 'pill-blue',
    module: 'pill-teal',
    requirement: 'pill-teal',
    test_case: 'pill-blue',
    work_item: 'pill-indigo',
    test_run: 'pill-pink',
    automation_run: 'pill-purple',
    milestone: 'pill-blue',
    test_suite: 'pill-teal',
    checklist: 'pill-teal',
    change_request: 'pill-amber',
    module_note: 'pill-amber',
    project_document: 'pill-blue',
    ingest: 'pill-orange',
    token: 'pill-purple',
    runner: 'pill-indigo',
    ai_chat: 'pill-purple',
    backup: 'pill-pink',
    cleanup: 'pill-red',
    notify: 'pill-orange',
    sso: 'pill-purple',
    trash: 'pill-red',
};

export function AuditGroup({ log }: { log: string }) {
    const t = useT();

    return (
        <span className={`pill pill-no-dot ${GROUP[log] ?? ''}`}>
            {t(`audit.log.${log}`)}
        </span>
    );
}

/** Khoá tài khoản và cấp Admin được ghi là "sửa tài khoản": gọi đúng tên để không lẫn với sửa hồ sơ. */
export function eventName(
    event: string,
    log: string,
    changes: AuditChanges,
): string {
    const next = changes?.attributes;

    if (log !== 'user' || event !== 'updated' || !next) {
        return event;
    }

    if ('is_admin' in next) {
        return next.is_admin ? 'admin_granted' : 'admin_revoked';
    }

    if ('disabled_at' in next) {
        return next.disabled_at ? 'user_locked' : 'user_unlocked';
    }

    return event;
}

type EventProps = { event: string; log: string; changes: AuditChanges };

export function isDangerous({ event, log, changes }: EventProps): boolean {
    return EVENTS[eventName(event, log, changes)]?.[0] === 'danger';
}

export default function AuditEvent({ event, log, changes }: EventProps) {
    const t = useT();
    const name = eventName(event, log, changes);
    const [tone, Icon] = EVENTS[name] ?? ['info', Pencil];

    return (
        <span className={`pill pill-no-dot ${PILL[tone]}`} data-tone={tone}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`audit.event.${name}`)}
        </span>
    );
}
