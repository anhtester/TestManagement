import { Head, Link, useForm } from '@inertiajs/react';
import { DatabaseBackup, RefreshCw, TriangleAlert } from 'lucide-react';
import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

type Props = {
    /** guest: chưa đăng nhập; member: đã đăng nhập nhưng không phải Admin */
    role: 'admin' | 'member' | 'guest';
    count: number | null;
    failure: { reason: string; backup: string | null } | null;
};

/** Mã mới, cơ sở dữ liệu cũ: Admin bấm một nút để sao lưu và nâng cấp. Người khác biết vì sao hệ thống dừng */
export default function Upgrade({ role, count, failure }: Props) {
    const t = useT();
    const form = useForm({});

    return (
        <>
            <Head title={t('upgrade.head')} />
            <div className="grid gap-6">
                {failure && (
                    <div className="callout callout-red" role="alert">
                        <TriangleAlert className="i" aria-hidden="true" />
                        <div className="grid min-w-0 gap-2">
                            <strong>{t('upgrade.failed_title')}</strong>
                            <span>
                                <CodeText
                                    text={
                                        failure.backup
                                            ? t('upgrade.failed_help', {
                                                  name: failure.backup,
                                              })
                                            : t('upgrade.failed_no_backup')
                                    }
                                />
                            </span>
                            <span className="break-words">
                                {t('upgrade.reason')}: {failure.reason}
                            </span>
                        </div>
                    </div>
                )}
                {role === 'admin' ? (
                    <>
                        <div className="grid gap-3">
                            <p>{t('upgrade.admin_help')}</p>
                            <ol className="grid list-decimal gap-2 pl-6">
                                {[1, 2, 3].map((n) => (
                                    <li key={n}>
                                        {t(`upgrade.step${n}`, {
                                            count: count ?? 0,
                                        })}
                                    </li>
                                ))}
                            </ol>
                        </div>
                        <div className="grid gap-3">
                            <Button
                                size="lg"
                                className="w-full"
                                disabled={form.processing}
                                data-test="upgrade"
                                onClick={() => form.post('/upgrade')}
                            >
                                {form.processing ? (
                                    <Spinner />
                                ) : (
                                    <DatabaseBackup />
                                )}
                                {t(
                                    form.processing
                                        ? 'upgrade.running'
                                        : 'upgrade.button',
                                )}
                            </Button>
                            <p className="muted text-center" aria-live="polite">
                                {t('upgrade.keep_open')}
                            </p>
                        </div>
                    </>
                ) : (
                    <>
                        <p>{t(`upgrade.${role}_help`)}</p>
                        <div className="grid gap-3">
                            {role === 'guest' && (
                                <Button size="lg" className="w-full" asChild>
                                    <Link href="/login">
                                        {t('auth.login.submit')}
                                    </Link>
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                size="lg"
                                className="w-full"
                                asChild
                            >
                                <a href="/upgrade">
                                    <RefreshCw />
                                    {t('upgrade.reload')}
                                </a>
                            </Button>
                            {role === 'member' && (
                                <Button
                                    variant="neutral"
                                    size="lg"
                                    className="w-full"
                                    asChild
                                >
                                    <Link
                                        href="/logout"
                                        method="post"
                                        as="button"
                                    >
                                        {t('auth.logout')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

Upgrade.layout = {
    title: 'upgrade.title',
    description: 'upgrade.description',
};
