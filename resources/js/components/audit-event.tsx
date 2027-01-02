import {
    BellOff,
    BellRing,
    Bot,
    ChartPie,
    CircleAlert,
    CircleCheck,
    CircleMinus,
    CirclePlus,
    CircleX,
    Clock,
    DatabaseBackup,
    Download,
    Eraser,
    FileInput,
    FlaskConical,
    KeyRound,
    SlidersHorizontal,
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
    view_all_granted: ['warn', ShieldAlert],
    view_all_revoked: ['warn', ShieldAlert],
    member_roles_changed: ['warn', KeyRound],
    permission_changed: ['warn', KeyRound],
    permissions_reset: ['warn', KeyRound],
    role_permissions_changed: ['warn', KeyRound],
    password_changed: ['warn', KeyRound],
    password_reset: ['warn', KeyRound],
    recovery_codes_generated: ['warn', KeyRound],
    recovery_code_used: ['warn', KeyRound],
    exported: ['warn', Download],
    audit_cleared: ['danger', Trash2],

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
    backup_restored: ['danger', DatabaseBackup],
    database_upgraded: ['good', DatabaseBackup],
    data_cleaned: ['danger', Eraser],
    cleanup_settings_updated: ['warn', Eraser],
    data_wiped: ['danger', Trash2],
    demo_created: ['good', FlaskConical],
    demo_removed: ['danger', Trash2],
    report_added: ['good', ChartPie],
    report_removed: ['danger', Trash2],
    notify_settings_updated: ['warn', BellRing],
    notify_telegram_removed: ['danger', BellOff],
    notify_mail_removed: ['danger', BellOff],
    mail_failed: ['danger', MailX],
    notify_failed: ['danger', BellOff],
    github_connected: ['good', Link2],
    github_updated: ['warn', KeyRound],
    github_paused: ['warn', CircleMinus],
    github_resumed: ['good', CircleCheck],
    github_disconnected: ['danger', Unlink],
    github_fetch_failed: ['danger', TriangleAlert],
    tracker_connected: ['good', Link2],
    tracker_updated: ['warn', KeyRound],
    tracker_paused: ['warn', CircleMinus],
    tracker_resumed: ['good', CircleCheck],
    tracker_disconnected: ['danger', Unlink],
    tracker_sync_failed: ['danger', TriangleAlert],
    issue_pushed: ['good', Link2],
    issue_linked: ['info', Link2],
    issue_synced: ['info', RotateCcw],
    issue_unlinked: ['warn', Unlink],
    chat_failed: ['danger', TriangleAlert],
    chat_web_sync_failed: ['danger', TriangleAlert],
    backup_failed: ['danger', TriangleAlert],
    backup_restore_failed: ['danger', TriangleAlert],
    database_upgrade_failed: ['danger', TriangleAlert],
    channel_linked: ['warn', BellRing],
    channel_unlinked: ['warn', BellOff],
    environment_added: ['good', CirclePlus],
    environment_removed: ['danger', Trash2],
    sso_linked: ['good', Link2],
    sso_unlinked: ['danger', Unlink],
    sso_signup: ['good', UserCheck],
    sso_settings_updated: ['warn', KeyRound],
    general_settings_updated: ['warn', SlidersHorizontal],
    sso_keys_removed: ['danger', KeyRound],
    recaptcha_updated: ['warn', KeyRound],
    recaptcha_removed: ['danger', KeyRound],
    label_created: ['good', CirclePlus],
    label_deleted: ['danger', Trash2],
    status_created: ['good', CirclePlus],
    status_deleted: ['danger', Trash2],
    type_created: ['good', CirclePlus],
    type_deleted: ['danger', Trash2],
};

/** Phân hệ để chữ thường, không màu (người dùng yêu cầu 23-12-2026): màu chỉ dành cho cột Thao tác */
export function AuditGroup({ log }: { log: string }) {
    const t = useT();

    return <span className="whitespace-nowrap">{t(`audit.log.${log}`)}</span>;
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

    if ('can_view_all' in next) {
        return next.can_view_all ? 'view_all_granted' : 'view_all_revoked';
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
