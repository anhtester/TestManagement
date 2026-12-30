import { Head, Link } from '@inertiajs/react';
import { GitPullRequestArrow, Plus } from 'lucide-react';
import { useState } from 'react';
import { ChangeKindPill } from '@/components/change-pills';
import CodeText from '@/components/code-text';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import RequirementTabs from '@/components/requirement-tabs';
import ImportButton from '@/components/import-button';
import { Button } from '@/components/ui/button';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { matches } from '@/lib/search';
import { CHANGE_KINDS } from '@/types/change';
import type { ChangeKind, ChangeRequest } from '@/types/change';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { ModuleRef } from '@/types/ticket';

type Row = ChangeRequest & {
    cases: number;
    open: number;
    kinds: Partial<Record<ChangeKind, number>>;
};

export default function ChangeRequestIndex({
    project,
    can,
    edit,
    changes,
    modules,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    edit: boolean;
    changes: Row[];
    modules: ModuleRef[];
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/requirements/change-requests`;
    const [q, setQ] = useState('');
    const [state, setState] = useState('');
    const [module, setModule] = useState('');
    const n = (value: number) => formatNumber(value, locale);
    const shown = changes.filter(
        (c) =>
            (state === '' || (state === 'open') === c.open > 0) &&
            (module === '' || c.module?.prefix === module) &&
            matches(q, c.code, c.title, c.module?.name),
    );
    const columns = useColumns<Row>('change-requests', [
        {
            id: 'change',
            sort: (c) => c.code,
            sortFirst: 'desc',
            label: t('audit.type.change_request'),
            headClass: 'w-[54%]',
            cell: (c) => (
                <>
                    <span className="code-chip">{c.code}</span>
                    <Link
                        className="text-link mt-1 block [overflow-wrap:anywhere]"
                        href={`${base}/${c.id}`}
                    >
                        {c.title}
                    </Link>
                    {c.module && (
                        <span className="block text-[var(--muted)]">
                            {c.module.name}
                        </span>
                    )}
                </>
            ),
        },
        {
            id: 'requirements',
            sort: (c) => Object.values(c.kinds).reduce((sum, v) => sum + v, 0),
            sortFirst: 'desc',
            label: 'Requirement',
            headClass: 'min-w-[240px]',
            cell: (c) => (
                <span className="flex flex-wrap gap-2">
                    {CHANGE_KINDS.filter((kind) => c.kinds[kind]).map(
                        (kind) => (
                            <ChangeKindPill
                                key={kind}
                                kind={kind}
                                count={c.kinds[kind]}
                            />
                        ),
                    )}
                </span>
            ),
        },
        {
            id: 'work',
            sort: (c) => c.open,
            sortFirst: 'desc',
            label: t('changes.work'),
            className: 'whitespace-nowrap',
            cell: (c) =>
                c.cases === 0
                    ? t('changes.no_work')
                    : c.open === 0
                      ? t('changes.all_done', { count: n(c.cases) })
                      : t('changes.left', {
                            open: n(c.open),
                            total: n(c.cases),
                        }),
        },
        {
            id: 'date',
            sort: (c) => c.changed_on,
            sortFirst: 'desc',
            label: t('changes.date'),
            className: 'whitespace-nowrap',
            cell: (c) =>
                c.changed_on ? formatDate(c.changed_on, locale) : '-',
        },
    ]);
    const create = edit && (
        <Button asChild>
            <Link href={`${base}/new`} data-test="new-change">
                <Plus />
                {t('changes.create')}
            </Link>
        </Button>
    );

    return (
        <>
            <Head title={`${t('changes.title')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <div className="grid gap-3">
                    <RequirementTabs project={project.code} />
                    <p className="muted">{t('changes.help')}</p>
                </div>
                {changes.length === 0 ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-gold"
                                aria-hidden="true"
                            >
                                <GitPullRequestArrow />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('changes.empty')}
                            </strong>
                            <span>
                                <CodeText text={t('changes.empty_help')} />
                            </span>
                            <span className="flex flex-wrap justify-center gap-3">
                                {can.import && (
                                    <ImportButton
                                        variant="outline"
                                        help={t('imports.in.changes')}
                                        accept=".md"
                                    />
                                )}
                                {create}
                            </span>
                        </div>
                    </section>
                ) : (
                    <section className="card grid gap-4">
                        <FilterBar
                            id="change-requests"
                            search={{
                                id: 'change-q',
                                value: q,
                                placeholder: t('changes.search'),
                                onChange: setQ,
                            }}
                            active={[state, module].filter(Boolean).length}
                            onClear={
                                q + state + module !== ''
                                    ? () => {
                                          setQ('');
                                          setState('');
                                          setModule('');
                                      }
                                    : undefined
                            }
                            end={
                                <>
                                    <ColumnMenu columns={columns} />
                                    {can.import && (
                                        <ImportButton
                                            help={t('imports.in.changes')}
                                            accept=".md"
                                        />
                                    )}
                                    {create}
                                </>
                            }
                        >
                            <FilterSelect
                                id="change-state"
                                label={t('audit.field.status')}
                                value={state}
                                options={['open', 'done'].map((value) => ({
                                    value,
                                    label: t(`changes.state.${value}`),
                                }))}
                                onChange={setState}
                            />
                            <FilterSelect
                                id="change-module"
                                searchable
                                label={t('assets.module')}
                                value={module}
                                options={modules.map((m) => ({
                                    value: m.prefix,
                                    label: `${m.prefix} · ${m.name}`,
                                }))}
                                onChange={setModule}
                            />
                        </FilterBar>
                        {shown.length === 0 ? (
                            <div className="empty">{t('assets.no_match')}</div>
                        ) : (
                            <DataTable
                                columns={columns}
                                rows={shown}
                                minWidth={960}
                            />
                        )}
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

ChangeRequestIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
