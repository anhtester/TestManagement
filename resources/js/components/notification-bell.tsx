import * as PopoverPrimitive from '@radix-ui/react-popover';
import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useState } from 'react';
import { agentName } from '@/components/agents/pills';
import LoadState from '@/components/load-state';
import { Button } from '@/components/ui/button';
import { useJson } from '@/hooks/use-json';
import { returnFocusForKeyboard } from '@/lib/focus';
import { formatDateTime } from '@/lib/audit';
import { postJson } from '@/lib/http';
import { useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type Notice = {
    id: string;
    kind:
        | 'assigned'
        | 'mentioned'
        | 'commented'
        | 'status'
        | 'retested'
        | 'run_assigned'
        | 'job_done'
        | 'job_failed'
        | 'automation_failed'
        | 'chat_done'
        | 'chat_failed'
        | 'chat_tests_failed'
        | 'chat_no_reply'
        | 'token_expiring'
        | 'token_today'
        | 'token_expired';
    /** số test case được giao, số ngày còn lại của token… */
    count?: number;
    /** null: do hệ thống báo, không có người làm */
    actor: string | null;
    status: string | null;
    /** tên cột lúc đổi; thông báo cũ không có thì dịch theo khoá */
    status_name?: string | null;
    key: string;
    title: string | null;
    read: boolean;
    created_at: string | null;
    url: string;
};

/** Một thông báo: câu mô tả, tên mục, giờ. Dùng ở chuông và trang Tất cả thông báo. */
export function NoticeBody({ notice: n }: { notice: Notice }) {
    const t = useT();
    const locale = useLocale();

    return (
        <>
            <span>
                {t(`notices.${n.kind}`, {
                    actor: n.kind.startsWith('job_')
                        ? agentName(n.actor ?? '')
                        : (n.actor ?? ''),
                    key: n.key,
                    count: n.count ?? 0,
                    status: n.status
                        ? (n.status_name ?? t(`tickets.status.${n.status}`))
                        : '',
                })}
            </span>
            <span>{n.title}</span>
            <time
                className="text-[var(--muted)]"
                dateTime={n.created_at ?? undefined}
            >
                {formatDateTime(n.created_at, locale)}
            </time>
        </>
    );
}

function NoticeList({
    onRead,
    onClose,
}: {
    onRead: (unread: number) => void;
    onClose: () => void;
}) {
    const t = useT();
    const { data, failed, retry } = useJson<{
        unread: number;
        items: Notice[];
    }>('/notifications');
    const [allRead, setAllRead] = useState(false);

    if (data === null) {
        return (
            <LoadState
                failed={failed}
                error={t('notices.failed')}
                onRetry={retry}
            />
        );
    }

    const read = async (id?: string) => {
        const res = await postJson<{ data: { unread: number } }>(
            '/notifications/read',
            id ? { id } : {},
        );

        if (res.ok) {
            onRead(res.data.data.unread);
        }

        return res.ok;
    };

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2 px-2">
                <strong className="font-semibold">{t('notices.title')}</strong>
                {data.unread > 0 && !allRead && (
                    <Button
                        variant="ghost"
                        size="sm"
                        data-test="read-all"
                        onClick={() => void read().then(setAllRead)}
                    >
                        {t('notices.read_all')}
                    </Button>
                )}
            </div>
            {data.items.length === 0 ? (
                <p className="muted px-2 pb-2">{t('notices.empty')}</p>
            ) : (
                <ul className="notices">
                    {data.items.map((n) => (
                        <li key={n.id}>
                            <a
                                href={n.url}
                                className={cn(
                                    'notice',
                                    !n.read && !allRead && 'is-unread',
                                )}
                                onClick={(e) => {
                                    void (n.read ? null : read(n.id));

                                    // giữ Ctrl để mở tab mới như link thường
                                    if (!e.ctrlKey && !e.metaKey) {
                                        e.preventDefault();
                                        onClose();
                                        router.visit(n.url);
                                    }
                                }}
                            >
                                <NoticeBody notice={n} />
                            </a>
                        </li>
                    ))}
                </ul>
            )}
            <Link
                href="/notifications/all"
                className="text-link justify-self-center px-2 py-1 font-semibold"
                data-test="all-notices"
                onClick={onClose}
            >
                {t('notices.see_all')}
            </Link>
        </div>
    );
}

/** Chuông thông báo trên thanh đầu trang. Số chưa đọc theo từng lần mở trang. */
export default function NotificationBell() {
    const t = useT();
    const { unread: shared } = usePage<{ unread: number }>().props;
    const [open, setOpen] = useState(false);
    /** Số vừa đọc xong trên trang này; server gửi số mới thì theo server */
    const [local, setLocal] = useState({ from: shared, count: shared });
    const unread = local.from === shared ? local.count : shared;

    return (
        <PopoverPrimitive.Root open={open} onOpenChange={setOpen}>
            <PopoverPrimitive.Trigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={
                        unread > 0
                            ? t('notices.unread', { count: unread })
                            : t('notices.title')
                    }
                    data-test="bell"
                >
                    <Bell />
                    {unread > 0 && (
                        <span className="bell__count" aria-hidden="true">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    )}
                </Button>
            </PopoverPrimitive.Trigger>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    onCloseAutoFocus={returnFocusForKeyboard}
                    align="end"
                    sideOffset={6}
                    collisionPadding={8}
                    className="popover"
                    aria-label={t('notices.title')}
                    // vị trí do Radix đặt ở khung ngoài
                    style={{
                        position: 'static',
                        width: 'min(440px, calc(100vw - 16px))',
                    }}
                >
                    <NoticeList
                        onRead={(count) => setLocal({ from: shared, count })}
                        onClose={() => setOpen(false)}
                    />
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
