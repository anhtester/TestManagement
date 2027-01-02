import { Head, router } from '@inertiajs/react';
import { Check, Search, Undo2, X } from 'lucide-react';
import { useState } from 'react';
import BatchStatus, { useBatchName } from '@/components/batch-status';
import ConfirmDialog from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import ImportRows, { ResultFilter } from '@/components/import-rows';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import { matches } from '@/lib/search';
import type { ImportBatch, ImportResult, ImportRow } from '@/types/import';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Item = {
    id: number;
    line: number;
    type: string;
    key: string;
    result: ImportResult;
    version_before: number | null;
    version_after: number | null;
    message: string | null;
};

/** Một lô nhập: từng dòng đã ghi gì, và nút hoàn tác cả lô */
export default function ImportShow({
    project,
    can,
    batch,
    items,
    plan,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    batch: ImportBatch & {
        messages: string[];
        reverted_by: string | null;
        reverted_at: string | null;
        can_revert: boolean;
        can_review: boolean;
        /** Người gửi đã xoá tài khoản: chỉ từ chối được */
        orphan: boolean;
        review_reason: string | null;
        reviewed_by: string | null;
        reviewed_at: string | null;
    };
    items: Item[];
    /** Lô đang chờ duyệt: từng dòng sẽ đổi gì */
    plan: ImportRow[] | null;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/imports`;
    const [filter, setFilter] = useState<ImportResult | null>(null);
    const [query, setQuery] = useState('');
    const [asking, setAsking] = useState<'revert' | 'reject' | null>(null);
    const name = useBatchName()(batch);
    const [busy, setBusy] = useState(false);
    const counts: Partial<Record<ImportResult, number>> = {};

    const rows = plan ?? items;

    for (const i of rows) {
        counts[i.result] = (counts[i.result] ?? 0) + 1;
    }

    const shown = rows.filter(
        (i) =>
            (!filter || i.result === filter) &&
            matches(query, i.key, i.message),
    );

    const act = (action: 'revert' | 'approve' | 'reject') => {
        setAsking(null);
        router.post(
            `${base}/${batch.code}/${action}`,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => {
                    setBusy(false);
                    setFilter(null); // kết quả từng dòng đã đổi
                },
            },
        );
    };

    return (
        <>
            <Head title={`${name} · ${project.code}`} />
            <ProjectLayout project={project} can={can} back={base}>
                <section className="card grid gap-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="grid min-w-0 gap-2 [overflow-wrap:anywhere]">
                            <Heading
                                variant="small"
                                title={name}
                                description={
                                    batch.file?.includes('/')
                                        ? batch.file
                                        : undefined
                                }
                            />
                            <span className="flex flex-wrap items-center gap-3">
                                <BatchStatus status={batch.status} />
                                <span className="text-[var(--muted)]">
                                    {batch.user ?? t('audit.system')}
                                    {' · '}
                                    {formatDateTime(batch.created_at, locale)}
                                </span>
                            </span>
                            {batch.reverted_at && (
                                <span className="text-[var(--muted)]">
                                    {t('imports.reverted_by', {
                                        name:
                                            batch.reverted_by ??
                                            t('audit.system'),
                                        time: formatDateTime(
                                            batch.reverted_at,
                                            locale,
                                        ),
                                    })}
                                </span>
                            )}
                        </div>
                        {batch.can_revert && (
                            <Button
                                variant="ghost-danger"
                                disabled={busy}
                                data-test="revert"
                                onClick={() => setAsking('revert')}
                            >
                                {busy ? <Spinner /> : <Undo2 />}
                                {t('imports.revert')}
                            </Button>
                        )}
                        {batch.can_review && (
                            <span className="form-actions">
                                <Button
                                    variant="ghost-danger"
                                    disabled={busy}
                                    data-test="reject"
                                    onClick={() => setAsking('reject')}
                                >
                                    <X />
                                    {t('imports.reject')}
                                </Button>
                                {!batch.orphan && (
                                    <Button
                                        variant="success"
                                        disabled={busy}
                                        data-test="approve"
                                        onClick={() => act('approve')}
                                    >
                                        {busy ? <Spinner /> : <Check />}
                                        {t('imports.approve')}
                                    </Button>
                                )}
                            </span>
                        )}
                    </div>
                    {(batch.token || batch.model) && (
                        <dl className="facts">
                            {(['token', 'agent', 'model'] as const).map(
                                (field) =>
                                    batch[field] && (
                                        <div key={field}>
                                            <dt>{t(`audit.field.${field}`)}</dt>
                                            <dd>{batch[field]}</dd>
                                        </div>
                                    ),
                            )}
                        </dl>
                    )}
                    {batch.orphan && (
                        <div className="callout callout-amber">
                            {t('imports.owner_gone')}
                        </div>
                    )}
                    {batch.review_reason && (
                        <div className="callout callout-amber">
                            <span>
                                {t(`imports.reason.${batch.review_reason}`)}
                                {batch.reviewed_at &&
                                    ` ${t('imports.reviewed_by', {
                                        name:
                                            batch.reviewed_by ??
                                            t('audit.system'),
                                        time: formatDateTime(
                                            batch.reviewed_at,
                                            locale,
                                        ),
                                    })}.`}
                            </span>
                        </div>
                    )}
                    {batch.messages.map((m) => (
                        <p
                            key={m}
                            className={
                                batch.status === 'blocked' ||
                                batch.status === 'failed'
                                    ? 'text-[var(--fail)]'
                                    : 'text-[var(--block)]'
                            }
                        >
                            {m}
                        </p>
                    ))}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <ResultFilter
                            counts={counts}
                            value={filter}
                            onChange={setFilter}
                        />
                        <div className="input-icon w-full sm:max-w-xs">
                            <Search className="i" aria-hidden="true" />
                            <Input
                                type="search"
                                aria-label={t('imports.search')}
                                placeholder={t('imports.search')}
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                            />
                        </div>
                    </div>
                    {shown.length === 0 ? (
                        <div className="empty">{t('common.no_results')}</div>
                    ) : (
                        <ImportRows
                            key={`${filter}-${query}`}
                            rows={shown.map((i) =>
                                'version_before' in i
                                    ? {
                                          ...i,
                                          versions: [
                                              i.version_before,
                                              i.version_after,
                                          ] as [number | null, number | null],
                                      }
                                    : i,
                            )}
                        />
                    )}
                </section>
            </ProjectLayout>
            {asking && (
                <ConfirmDialog
                    title={t(`imports.${asking}`)}
                    description={t(`imports.${asking}_help`)}
                    confirm={t(`imports.${asking}`)}
                    onConfirm={() => act(asking)}
                    onClose={() => setAsking(null)}
                />
            )}
        </>
    );
}

ImportShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
