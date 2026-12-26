import ItemText from '@/components/item-text';
import { formatDateTime } from '@/lib/audit';
import { Head, Link, router } from '@inertiajs/react';
import {
    Check,
    CirclePlay,
    Pencil,
    RotateCcw,
    SkipForward,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import CopyKey from '@/components/copy-key';
import { DeprecatedPill, PlatformLabel } from '@/components/asset-pills';
import {
    CaseActionPill,
    CaseStatusPill,
    ChangeKindPill,
} from '@/components/change-pills';
import ConfirmDialog from '@/components/confirm-dialog';
import { HistoryDialog } from '@/components/history-list';
import Markdown from '@/components/markdown';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import type { Platform } from '@/types/asset';
import type { ChangeCase, ChangeKind, ChangeRequest } from '@/types/change';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

export default function ChangeRequestShow({
    project,
    can,
    edit,
    resolve,
    change,
    requirements,
    cases,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    edit: boolean;
    /** Đánh dấu đã xử lý */
    resolve: boolean;
    change: ChangeRequest & {
        description: string | null;
        creator: string | null;
        source_file: string | null;
        ticket: { number: number; key: string; title: string } | null;
    };
    requirements: {
        key: string;
        kind: ChangeKind;
        known: boolean;
        title: string | null;
        covered: boolean;
    }[];
    cases: ChangeCase[];
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const url = `${root}/requirements/change-requests/${change.id}`;
    const [deleting, setDeleting] = useState(false);
    const open = cases.filter((c) => c.status === 'open');
    const updated = open.filter((c) => c.updated);
    const platforms = [
        ...new Set(cases.map((c) => c.platform).filter(Boolean)),
    ] as Platform[];
    const mark = (items: number[], status: ChangeCase['status']) =>
        router.post(
            `${url}/resolve`,
            { items, status },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title={`${change.code} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                back={`${root}/requirements/change-requests`}
            >
                <section className="card grid gap-5">
                    <header className="flex flex-wrap items-start justify-between gap-4">
                        <div className="grid min-w-0 gap-2">
                            <span className="flex flex-wrap items-center gap-2">
                                <CopyKey value={change.code} />
                                {change.module && (
                                    <span className="tag">
                                        {change.module.name}
                                    </span>
                                )}
                            </span>
                            <h2 className="[overflow-wrap:anywhere]">
                                {change.title}
                            </h2>
                            <span className="text-[var(--muted)]">
                                {[
                                    change.changed_on &&
                                        formatDate(change.changed_on, locale),
                                    change.creator,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                            {change.ticket && (
                                <Link
                                    className="text-link"
                                    href={`${root}/ticket/${change.ticket.key}`}
                                >
                                    {change.ticket.key} · {change.ticket.title}
                                </Link>
                            )}
                        </div>
                        <div className="ml-auto flex flex-wrap justify-end gap-2">
                            <HistoryDialog
                                projectCode={project.code}
                                type="change_request"
                                id={change.id}
                                itemKey={change.code}
                            />
                            {edit && (
                                <>
                                    <Button
                                        variant="ghost-danger"
                                        size="sm"
                                        onClick={() => setDeleting(true)}
                                    >
                                        <Trash2 />
                                        {t('common.delete')}
                                    </Button>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={`${url}/edit`}
                                            data-test="edit-change"
                                        >
                                            <Pencil />
                                            {t('tickets.edit')}
                                        </Link>
                                    </Button>
                                </>
                            )}
                            {can.manageRuns &&
                                platforms.map((platform) => (
                                    <Button
                                        key={platform}
                                        variant="outline"
                                        size="sm"
                                        asChild
                                    >
                                        <Link
                                            href={`${root}/runs/new?change=${change.id}&platform=${platform}`}
                                        >
                                            <CirclePlay />
                                            {t('changes.run', {
                                                platform: t(
                                                    `assets.platform.${platform}`,
                                                ),
                                            })}
                                        </Link>
                                    </Button>
                                ))}
                        </div>
                    </header>
                    {change.description && (
                        <Markdown rich text={change.description} />
                    )}
                </section>

                <section className="card grid gap-4">
                    <h3>{t('changes.requirements')}</h3>
                    <ul className="grid gap-3">
                        {requirements.map((r) => (
                            <li
                                key={r.key}
                                className="flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <ChangeKindPill kind={r.kind} />
                                {r.known ? (
                                    <Link
                                        className="code-chip"
                                        href={`${root}/requirements?open=${r.key}`}
                                    >
                                        {r.key}
                                    </Link>
                                ) : (
                                    <span className="code-chip">{r.key}</span>
                                )}
                                {r.title && <Markdown inline text={r.title} />}
                                {!r.known && (
                                    <span className="text-[var(--block)]">
                                        {t('assets.req_missing')}
                                    </span>
                                )}
                                {r.known &&
                                    !r.covered &&
                                    r.kind !== 'removed' && (
                                        <span className="text-[var(--block)]">
                                            {t('changes.uncovered')}
                                        </span>
                                    )}
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="card grid gap-4">
                    <header className="flex flex-wrap items-start justify-between gap-3">
                        <div className="grid gap-1">
                            <h3>{t('changes.work')}</h3>
                            <p className="muted" aria-live="polite">
                                {cases.length === 0
                                    ? t('changes.no_impact')
                                    : t('changes.left', {
                                          open: open.length,
                                          total: cases.length,
                                      })}
                            </p>
                        </div>
                        {resolve && updated.length > 0 && (
                            <Button
                                variant="success"
                                size="sm"
                                className="h-auto min-h-[var(--control-sm)] max-w-full py-1 leading-[var(--lh-body)] whitespace-normal"
                                data-test="resolve-updated"
                                onClick={() =>
                                    mark(
                                        updated.map((c) => c.id),
                                        'done',
                                    )
                                }
                            >
                                <Check />
                                {t('changes.resolve_updated', {
                                    count: updated.length,
                                })}
                            </Button>
                        )}
                    </header>
                    <ul className="grid gap-0" data-test="impact-items">
                        {cases.map((c) => (
                            <li
                                key={c.id}
                                className="grid gap-3 border-t border-[var(--border)] py-4 first:border-t-0 lg:grid-cols-[minmax(0,1fr)_auto]"
                            >
                                <div className="grid min-w-0 content-start gap-2">
                                    <span className="flex flex-wrap items-center gap-2">
                                        <CaseActionPill action={c.action} />
                                        {c.key &&
                                            (c.known ? (
                                                <Link
                                                    className="code-chip"
                                                    href={`${root}/test-cases?open=${c.key}`}
                                                >
                                                    {c.key}
                                                </Link>
                                            ) : (
                                                <span className="code-chip">
                                                    {c.key}
                                                </span>
                                            ))}
                                        {c.platform && (
                                            <PlatformLabel
                                                platform={c.platform}
                                            />
                                        )}
                                        <CaseStatusPill status={c.status} />
                                        {c.deprecated && <DeprecatedPill />}
                                        {c.updated && c.status === 'open' && (
                                            <span className="pill pill-no-dot pill-green">
                                                {t(
                                                    `changes.updated.${c.action}`,
                                                )}
                                            </span>
                                        )}
                                        {c.key && !c.known && (
                                            <span className="text-[var(--block)]">
                                                {t('automation.unknown_case')}
                                            </span>
                                        )}
                                    </span>
                                    {c.title && (
                                        <Markdown inline text={c.title} />
                                    )}
                                    {c.requirements && (
                                        <span className="[overflow-wrap:anywhere] text-[var(--muted)]">
                                            <ItemText text={c.requirements} />
                                        </span>
                                    )}
                                    {c.reason && <Markdown text={c.reason} />}
                                    {c.resolved_by && (
                                        <span className="text-[var(--muted)]">
                                            {t('changes.resolved_by', {
                                                name: c.resolved_by,
                                                date: formatDateTime(
                                                    c.resolved_at ?? '',
                                                    locale,
                                                ),
                                            })}
                                        </span>
                                    )}
                                </div>
                                {resolve && (
                                    <span className="flex flex-wrap content-start gap-2">
                                        {c.status === 'open' ? (
                                            <>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        mark([c.id], 'skipped')
                                                    }
                                                >
                                                    <SkipForward />
                                                    {t('changes.skip')}
                                                </Button>
                                                <Button
                                                    variant="ghost-success"
                                                    size="sm"
                                                    data-test={`resolve-${c.key ?? 'new'}`}
                                                    onClick={() =>
                                                        mark([c.id], 'done')
                                                    }
                                                >
                                                    <Check />
                                                    {t('changes.resolve')}
                                                </Button>
                                            </>
                                        ) : (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    mark([c.id], 'open')
                                                }
                                            >
                                                <RotateCcw />
                                                {t('changes.reopen')}
                                            </Button>
                                        )}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            </ProjectLayout>
            {deleting && (
                <ConfirmDialog
                    title={t('plans.delete_title', { name: change.code })}
                    description={t('changes.delete_help')}
                    confirm={t('common.delete')}
                    onClose={() => setDeleting(false)}
                    onConfirm={() => router.delete(url)}
                />
            )}
        </>
    );
}

ChangeRequestShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
