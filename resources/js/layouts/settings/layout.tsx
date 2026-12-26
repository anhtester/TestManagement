import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { FoldHead, useFold } from '@/components/fold';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { settingsPages } from '@/lib/settings-pages';
import { cn, toUrl } from '@/lib/utils';

/**
 * Khung trang Cài đặt: menu con bên trái (dọc trên màn rộng, ngang trên điện thoại),
 * nội dung bên phải trong các thẻ (mỗi khối một .card).
 */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const t = useT();
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const fold = useFold('settings');

    return (
        <div className="p-4 md:p-6">
            <Heading
                title={t('settings.title')}
                description={t('settings.description')}
            />

            <div className={cn('settings-split', fold.folded && 'is-folded')}>
                <nav
                    className="fold flex flex-wrap gap-2 lg:flex-col lg:gap-1"
                    aria-label={t('settings.title')}
                >
                    <FoldHead fold={fold} name={t('settings.menu')} />
                    {settingsPages.map((item) => {
                        const active = isCurrentOrParentUrl(item.href);

                        return (
                            <Link
                                key={toUrl(item.href)}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'btn btn-ghost justify-start',
                                    active &&
                                        '!bg-[var(--accent-bg)] font-semibold !text-[var(--accent)]',
                                )}
                            >
                                {item.icon && <item.icon />}
                                {t(item.title)}
                            </Link>
                        );
                    })}
                </nav>

                <div className="grid min-w-0 gap-6 lg:max-w-4xl">
                    {children}
                </div>
            </div>
        </div>
    );
}
