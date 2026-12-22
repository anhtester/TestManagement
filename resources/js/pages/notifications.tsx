import { Head, Link, router } from '@inertiajs/react';
import { BellOff, CheckCheck } from 'lucide-react';
import Heading from '@/components/heading';
import { NoticeBody } from '@/components/notification-bell';
import type { Notice } from '@/components/notification-bell';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { Button } from '@/components/ui/button';
import { postJson } from '@/lib/http';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/**
 * Tất cả thông báo (người dùng yêu cầu 22-12-2026): cái chuông chỉ hiện 50 cái mới nhất, trang này xem hết, lọc chưa đọc.
 * Bấm một thông báo là đánh dấu đã đọc và mở mục đó.
 */
export default function Notifications({
    filter,
    unreadCount,
    notices,
}: {
    filter: '' | 'unread';
    unreadCount: number;
    notices: Paginated<Notice>;
}) {
    const t = useT();
    const locale = useLocale();
    const reload = () =>
        router.reload({ only: ['notices', 'unreadCount', 'unread'] });

    const open = (n: Notice, e: React.MouseEvent) => {
        if (!n.read) {
            void postJson('/notifications/read', { id: n.id });
        }

        // giữ Ctrl để mở tab mới như link thường
        if (!e.ctrlKey && !e.metaKey) {
            e.preventDefault();
            router.visit(n.url);
        }
    };

    return (
        <>
            <Head title={t('notices.title')} />
            <div className="mx-auto grid w-full max-w-4xl gap-4 p-4 md:p-6">
                <Heading
                    title={t('notices.title')}
                    description={t('notices.page_help')}
                />
                <section className="card grid gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <nav className="seg" aria-label={t('notices.title')}>
                            {(['', 'unread'] as const).map((f) => (
                                <Link
                                    key={f || 'all'}
                                    href={
                                        f
                                            ? '/notifications/all?filter=unread'
                                            : '/notifications/all'
                                    }
                                    aria-current={
                                        filter === f ? 'page' : undefined
                                    }
                                    preserveScroll
                                    data-test={`notices-${f || 'all'}`}
                                >
                                    {f
                                        ? t('notices.filter_unread', {
                                              count: formatNumber(
                                                  unreadCount,
                                                  locale,
                                              ),
                                          })
                                        : t('notices.filter_all')}
                                </Link>
                            ))}
                        </nav>
                        {unreadCount > 0 && (
                            <Button
                                variant="outline"
                                size="sm"
                                data-test="read-all"
                                onClick={() =>
                                    void postJson(
                                        '/notifications/read',
                                        {},
                                    ).then(reload)
                                }
                            >
                                <CheckCheck />
                                {t('notices.read_all')}
                            </Button>
                        )}
                    </div>
                    {notices.data.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-slate"
                                aria-hidden="true"
                            >
                                <BellOff />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t(
                                    filter
                                        ? 'notices.empty_unread'
                                        : 'notices.empty',
                                )}
                            </strong>
                        </div>
                    ) : (
                        <ul
                            className="notices notices--page"
                            data-test="notice-list"
                        >
                            {notices.data.map((n) => (
                                <li key={n.id}>
                                    <a
                                        href={n.url}
                                        className={cn(
                                            'notice',
                                            !n.read && 'is-unread',
                                        )}
                                        onClick={(e) => open(n, e)}
                                    >
                                        <NoticeBody notice={n} />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pager page={notices} />
                </section>
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [{ title: 'notices.title', href: '/notifications/all' }],
};
