import { Link, router, useForm } from '@inertiajs/react';
import { FlaskConical, FolderOpen, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import ConfirmPhrase from '@/components/confirm-phrase';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

const COUNTS = [
    'projects',
    'requirements',
    'test_cases',
    'runs',
    'automation',
    'tickets',
    'files',
] as const;

export type DataCounts = Record<(typeof COUNTS)[number], number>;

/** Dữ liệu mẫu: tạo một dự án để xem thử, xem xong xoá bằng một nút */
export function DemoCard({
    demo,
}: {
    demo: { code: string; name: string } | null;
}) {
    const t = useT();
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const track = {
        onStart: () => setBusy(true),
        onFinish: () => {
            setBusy(false);
            setAsking(false);
        },
    };

    return (
        <section className="card grid gap-4" data-tour="cleanup-demo">
            <div className="grid gap-1">
                <h2 className="text-xl">{t('admin.demo.title')}</h2>
                <p className="muted">
                    <CodeText
                        text={
                            demo
                                ? t('admin.demo.exists', demo)
                                : t('admin.demo.help')
                        }
                    />
                </p>
            </div>
            <div className="flex flex-wrap gap-3">
                {demo ? (
                    <>
                        <Button
                            variant="destructive"
                            disabled={busy}
                            data-test="remove-demo"
                            onClick={() => setAsking(true)}
                        >
                            {busy ? <Spinner /> : <Trash2 />}
                            {t('admin.demo.remove')}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={`/projects/${demo.code}`}>
                                <FolderOpen />
                                {t('admin.demo.open')}
                            </Link>
                        </Button>
                    </>
                ) : (
                    <Button
                        disabled={busy}
                        data-test="create-demo"
                        onClick={() => router.post('/admin/demo', {}, track)}
                    >
                        {busy ? <Spinner /> : <FlaskConical />}
                        {t(busy ? 'admin.demo.creating' : 'admin.demo.create')}
                    </Button>
                )}
            </div>
            {asking && demo && (
                <ConfirmDialog
                    title={t('admin.demo.remove_title')}
                    description={t('admin.demo.remove_help', demo)}
                    confirm={t('admin.demo.remove')}
                    disabled={busy}
                    onClose={() => setAsking(false)}
                    onConfirm={() =>
                        router.delete('/admin/demo', {
                            preserveScroll: true,
                            ...track,
                        })
                    }
                />
            )}
        </section>
    );
}

/** Xoá sạch mọi dự án: hiện rõ mất những gì, bắt gõ câu xác nhận; server tự sao lưu trước */
export function WipeCard({ counts }: { counts: DataCounts }) {
    const t = useT();
    const locale = useLocale();
    const [asking, setAsking] = useState(false);
    const form = useForm({ confirm: '' });
    const phrase = t('admin.wipe.phrase');
    const close = () => {
        if (!form.processing) {
            setAsking(false);
            form.reset();
            form.clearErrors();
        }
    };
    const submit = () =>
        form.delete('/admin/data', {
            preserveScroll: true,
            onSuccess: () => {
                setAsking(false);
                form.reset();
            },
        });

    return (
        <section
            className="card grid gap-4 border-[var(--fail)]"
            data-tour="cleanup-wipe"
        >
            <div className="grid gap-1">
                <h2 className="text-xl">{t('admin.wipe.title')}</h2>
                <p className="muted">
                    {t(
                        counts.projects === 0
                            ? 'admin.wipe.empty'
                            : 'admin.wipe.help',
                    )}
                </p>
            </div>
            <div>
                <Button
                    variant="destructive"
                    disabled={counts.projects === 0}
                    data-test="wipe"
                    onClick={() => setAsking(true)}
                >
                    <Trash2 />
                    {t('admin.wipe.button')}
                </Button>
            </div>
            {asking && (
                <ConfirmDialog
                    title={t('admin.wipe.confirm_title')}
                    description={t('admin.wipe.confirm_help')}
                    confirm={t(
                        form.processing
                            ? 'admin.wipe.wiping'
                            : 'admin.wipe.button',
                    )}
                    disabled={form.processing || form.data.confirm === ''}
                    onClose={close}
                    onConfirm={submit}
                >
                    <ul className="grid gap-x-8 gap-y-1 sm:grid-cols-2">
                        {COUNTS.map((key) => (
                            <li
                                key={key}
                                className="flex justify-between gap-4"
                            >
                                <span>{t(`admin.wipe.count.${key}`)}</span>
                                <strong>
                                    {formatNumber(counts[key], locale)}
                                </strong>
                            </li>
                        ))}
                    </ul>
                    <ConfirmPhrase
                        id="wipe-confirm"
                        phrase={phrase}
                        value={form.data.confirm}
                        error={form.errors.confirm}
                        disabled={form.processing}
                        onChange={(value) => form.setData('confirm', value)}
                        onSubmit={submit}
                    />
                </ConfirmDialog>
            )}
        </section>
    );
}
