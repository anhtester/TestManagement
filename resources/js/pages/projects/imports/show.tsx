import { Head, router } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { useState } from 'react';
import BatchStatus from '@/components/batch-status';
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
import type { ImportBatch, ImportResult } from '@/types/import';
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
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    batch: ImportBatch & {
        messages: string[];
        reverted_by: string | null;
        reverted_at: string | null;
        can_revert: boolean;
    };
    items: Item[];
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/imports`;
    const [filter, setFilter] = useState<ImportResult | null>(null);
    const [query, setQuery] = useState('');
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const counts: Partial<Record<ImportResult, number>> = {};

    for (const i of items) {
        counts[i.result] = (counts[i.result] ?? 0) + 1;
    }

    const shown = items.filter(
        (i) =>
            (!filter || i.result === filter) &&
            matches(query, i.key, i.message),
    );

    const revert = () => {
        setAsking(false);
        router.post(
            `${base}/${batch.code}/revert`,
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
            <Head title={`${batch.file ?? batch.code} · ${project.code}`} />
            <ProjectLayout project={project} can={can} back={base}>
                <section className="card grid gap-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="grid min-w-0 gap-2 [overflow-wrap:anywhere]">
                            <Heading
                                variant="small"
                                title={batch.file?.split('/').pop() ?? ''}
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
                                onClick={() => setAsking(true)}
                            >
                                {busy ? <Spinner /> : <Undo2 />}
                                {t('imports.revert')}
                            </Button>
                        )}
                    </div>
                    {batch.messages.map((m) => (
                        <p key={m} className="text-[var(--fail)]">
                            {m}
                        </p>
                    ))}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <ResultFilter
                            counts={counts}
                            value={filter}
                            onChange={setFilter}
                        />
                        <Input
                            type="search"
                            className="w-full sm:max-w-xs"
                            aria-label={t('imports.search')}
                            placeholder={t('imports.search')}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                        />
                    </div>
                    {shown.length === 0 ? (
                        <div className="empty">{t('common.no_results')}</div>
                    ) : (
                        <ImportRows
                            key={`${filter}-${query}`}
                            rows={shown.map((i) => ({
                                ...i,
                                versions: [i.version_before, i.version_after],
                            }))}
                        />
                    )}
                </section>
            </ProjectLayout>
            {asking && (
                <ConfirmDialog
                    title={t('imports.revert')}
                    description={t('imports.revert_help')}
                    confirm={t('imports.revert')}
                    onConfirm={revert}
                    onClose={() => setAsking(false)}
                />
            )}
        </>
    );
}

ImportShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
