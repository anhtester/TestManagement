import { formatDate } from '@/lib/i18n';
import type { Locale } from '@/types/preferences';

export type AuditChanges = {
    attributes?: Record<string, unknown>;
    old?: Record<string, unknown>;
} | null;

/** Một dòng chi tiết để đọc: "Trạng thái review: Nháp → Đã duyệt" */
export type AuditLine = { label: string; old?: string; value: string };

type Translate = (key: string) => string;

/** Số nội bộ hoặc trùng thông tin đã hiện ở cột khác */
const HIDDEN = [
    'created_by',
    'updated_by',
    'deleted_by',
    'user_id',
    'id',
    'role',
];

/** Ngày giờ theo ngôn ngữ và múi giờ của máy người xem */
export function formatDateTime(iso: string | null, locale: Locale): string {
    if (!iso) {
        return '-';
    }

    return new Date(iso).toLocaleString(locale === 'en' ? 'en-US' : 'vi-VN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
}

/** Trường chưa có bản dịch thì hiện tên gốc */
function label(field: string, t: Translate): string {
    const key = `audit.field.${field}`;
    const text = t(key);

    return text === key ? field : text;
}

/** Trạng thái và loại ticket dùng chung tên trường với requirement, test case nên dò theo giá trị */
const VALUES: Record<string, string[]> = {
    status: ['audit.value', 'tickets.status', 'runs.status', 'jobs.status'],
    reason: ['jobs.error', 'notify.error', 'ai_chat.error', 'sso.error'],
    channel: ['notify.channel'],
    channels_on: ['notify.channel'],
    channels_off: ['notify.channel'],
    mail_server: ['audit.field'],
    mail_kind: ['audit.mail'],
    changed: ['audit.sso'],
    kind: ['audit.kind'],
    type: ['tickets.type'],
    priority: ['assets.level'],
    bug_priority: ['assets.level'],
    result: ['runs.outcome'],
    severity: ['bugs.severity'],
    lang: ['preferences.lang'],
    theme: ['preferences.theme'],
    primary: ['preferences.primary'],
    accent: ['preferences.accent'],
    sidebar: ['preferences.sidebar'],
    density: ['preferences.density'],
    text_weight: ['preferences.text_weight'],
    resolution: ['bugs.resolution'],
    retest: ['bugs.retest'],
    runner_mode: ['runners.mode'],
};

/**
 * Trường trùng tên nhưng khác nghĩa theo đối tượng: trạng thái của lần chạy, mốc release, job… tra đúng bộ chữ của nó
 * trước, không thì lần chạy đang mở hiện "Chờ trả lời" (chữ của AMB).
 */
const VALUES_BY_LOG: Record<string, Record<string, string[]>> = {
    test_run: { status: ['runs.status'] },
    work_item: { status: ['tickets.status'] },
    milestone: { status: ['plans.status'] },
    runner: { status: ['jobs.status'] },
    change_request: { status: ['changes.status'] },
    checklist: { type: ['checklists.type'] },
};

function show(
    field: string,
    value: unknown,
    t: Translate,
    locale: Locale,
    log?: string,
): string {
    if (value === null || value === undefined || value === '') {
        return t('audit.value.empty');
    }

    if (typeof value === 'boolean') {
        return t(value ? 'audit.value.yes' : 'audit.value.no');
    }

    if (Array.isArray(value)) {
        return value.length
            ? value.map((v) => show(field, v, t, locale, log)).join(', ')
            : t('audit.value.empty');
    }

    if (typeof value === 'object') {
        return Object.entries(value)
            .map(([k, v]) => `${label(k, t)} = ${show(k, v, t, locale, log)}`)
            .join(', ');
    }

    const text = typeof value === 'string' ? value : JSON.stringify(value);

    if (/^\d{4}-\d{2}-\d{2}T/.test(text)) {
        return formatDateTime(text, locale);
    }

    if (['due_date', 'found_on', 'before'].includes(field)) {
        return formatDate(text, locale);
    }

    // giá trị có tên hiển thị: vai trò, quyền, trạng thái, nhóm và thao tác trong bộ lọc đã xuất
    for (const group of [
        ...((log ? VALUES_BY_LOG[log]?.[field] : undefined) ?? []),
        ...(VALUES[field] ?? []),
    ]) {
        if (t(`${group}.${text}`) !== `${group}.${text}`) {
            return t(`${group}.${text}`);
        }
    }

    const prefix = {
        role: 'roles',
        roles: 'roles',
        permission: 'perm',
        granted: 'perm',
        revoked: 'perm',
        review_status: 'audit.value',
        groups: 'audit.value',
        log: 'audit.log',
        event: 'audit.event',
    }[field];
    const key = `${prefix}.${text}`;

    return prefix && t(key) !== key ? t(key) : text;
}

function describe(
    field: string,
    value: unknown,
    old: Record<string, unknown> | undefined,
    t: Translate,
    locale: Locale,
    log?: string,
): Omit<AuditLine, 'label'> {
    return {
        old:
            old && field in old
                ? show(field, old[field], t, locale, log)
                : undefined,
        value: show(field, value, t, locale, log),
    };
}

/** Các trường đã đổi. Lúc mới tạo chỉ liệt kê trường có giá trị. log: nhóm nhật ký, để đọc đúng nghĩa của trường trùng tên. */
export function changeLines(
    changes: AuditChanges,
    t: Translate,
    locale: Locale,
    log?: string,
): AuditLine[] {
    const old = changes?.old;

    return Object.entries(changes?.attributes ?? {})
        .filter(
            ([field, value]) =>
                !HIDDEN.includes(field) &&
                (old !== undefined || (value !== null && value !== '')),
        )
        .map(([field, value]) => ({
            label: label(field, t),
            // đường dẫn file ảnh không giúp gì cho người đọc
            ...(field === 'avatar_path' && value
                ? { value: t('audit.value.changed') }
                : describe(field, value, old, t, locale, log)),
        }));
}
/** Thông tin kèm theo: thay đổi vai trò / quyền của thành viên, email, IP… */
export function propertyLines(
    properties: Record<string, unknown>,
    t: Translate,
    locale: Locale,
): AuditLine[] {
    const { old, attributes, permission, ...rest } = properties;
    const lines = Object.entries(rest)
        .filter(([key]) => !HIDDEN.includes(key))
        .map(([key, value]) => ({
            label: label(key, t),
            value: show(key, value, t, locale),
        }));

    if (attributes === undefined) {
        return lines;
    }

    // thành viên: đổi một quyền (true / false) hoặc đổi danh sách vai trò
    return [
        {
            label:
                permission === undefined
                    ? label('roles', t)
                    : show('permission', permission, t, locale),
            old:
                Array.isArray(old) && old.length === 0
                    ? undefined // người mới vào project
                    : show('roles', old, t, locale),
            value: show('roles', attributes, t, locale),
        },
        ...lines,
    ];
}
