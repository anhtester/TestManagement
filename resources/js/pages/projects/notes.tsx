import { Head, Link, router } from '@inertiajs/react';
import AssetBrowser, {
    AssetDetail,
    assetUrl,
    ContentSection,
    Fact,
} from '@/components/asset-browser';
import { NoteLevelDot, NoteStatusPill } from '@/components/asset-pills';
import FilterSelect from '@/components/filter-select';
import type { Paginated } from '@/components/pager';
import {
    AssetActions,
    assetFields,
    CreateAssetButton,
} from '@/components/assets/asset-form-dialog';
import RequirementTabs from '@/components/requirement-tabs';
import { PersonLabel } from '@/components/tickets/pills';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import type { AssetFilters, TreeModule } from '@/types/asset';
import type { NoteKind, NoteLevel, NoteStatus } from '@/types/note';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Member, Person } from '@/types/ticket';

type Row = {
    id: number;
    key: string;
    title: string | null;
    level: NoteLevel | null;
    status: NoteStatus | null;
    assignee: Person | null;
};

type Item = Row & {
    impact: string | null;
    assumption: string | null;
    status_note: string | null;
    conclusion: string | null;
    description: string | null;
    mitigation: string | null;
    version: number;
    source_file: string | null;
    updated_at: string | null;
    module: { prefix: string; name: string };
};

const SECTIONS = {
    ambiguity: ['conclusion', 'impact', 'assumption'],
    risk: ['description', 'mitigation'],
} as const;

const PAGES = {
    ambiguity: 'requirements/ambiguities',
    risk: 'requirements/risks',
} as const;

function Detail({
    project,
    kind,
    item,
    closeUrl,
    can,
    modules,
    members,
}: {
    project: string;
    kind: NoteKind;
    item: Item;
    closeUrl: string;
    can: ProjectAbilities;
    modules: { prefix: string; name: string }[];
    members: Member[];
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <AssetDetail
            project={project}
            type="module_note"
            item={item}
            closeUrl={closeUrl}
            actions={
                (can.editRequirements || can.deleteRequirements) && (
                    <AssetActions
                        project={project}
                        kind={kind}
                        fields={assetFields(kind, t)}
                        modules={modules}
                        module={item.module.prefix}
                        canEdit={can.editRequirements}
                        canDelete={can.deleteRequirements}
                        item={{
                            key: item.key,
                            version: item.version,
                            values: { ...item, question: item.title },
                        }}
                    />
                )
            }
            badges={
                kind === 'ambiguity' && (
                    <>
                        {item.status && <NoteStatusPill status={item.status} />}
                        <NoteLevelDot level={item.level} />
                    </>
                )
            }
        >
            {kind === 'ambiguity' && (
                <div className="field sm:max-w-md">
                    <Label htmlFor="note-assignee">{t('notes.assignee')}</Label>
                    {can.editRequirements ? (
                        <Combobox
                            id="note-assignee"
                            searchable
                            value={String(item.assignee?.id ?? '')}
                            placeholder={item.assignee?.name}
                            options={[
                                { value: '', label: t('notes.no_assignee') },
                                ...members.map((m) => personOption(m, t)),
                            ]}
                            onChange={(id) =>
                                router.patch(
                                    `/projects/${project}/requirements/ambiguities/${encodeURIComponent(item.key)}/assignee`,
                                    { assignee_id: id ? Number(id) : null },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                        />
                    ) : (
                        <PersonLabel person={item.assignee} />
                    )}
                </div>
            )}
            {SECTIONS[kind].map((field) => (
                <ContentSection
                    key={field}
                    label={t(`audit.field.${field}`)}
                    text={item[field]}
                />
            ))}
            <dl className="facts border-t border-[var(--border)] pt-4">
                <Fact label={t('assets.module')}>
                    <Link
                        className="text-link"
                        href={assetUrl(project, 'requirements', {
                            module: item.module.prefix,
                        })}
                    >
                        {item.module.name}
                    </Link>
                </Fact>
                {item.status_note && (
                    <Fact label={t('audit.field.status_note')}>
                        {item.status_note}
                    </Fact>
                )}
                <Fact label={t('assets.updated_at')}>
                    {formatDateTime(item.updated_at, locale)}
                </Fact>
                {item.source_file && (
                    <Fact label={t('assets.source_file')} wide>
                        {item.source_file}
                    </Fact>
                )}
            </dl>
        </AssetDetail>
    );
}

/** Điểm chưa rõ (AMB) hoặc rủi ro (RISK) của dự án, theo module */
export default function Notes({
    project,
    can,
    kind,
    filters,
    tree,
    waiting,
    usesAssignee,
    members,
    items,
    item,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    kind: NoteKind;
    filters: AssetFilters;
    tree: TreeModule[];
    /** Số AMB chưa có câu trả lời trong module đang chọn */
    waiting: number;
    /** Đã giao câu hỏi nào cho ai trả lời chưa */
    usesAssignee: boolean;
    members: Member[];
    items: Paginated<Row>;
    item: Item | null;
}) {
    const t = useT();
    const locale = useLocale();
    const isRisk = kind === 'risk';
    const title = t(isRisk ? 'notes.risks' : 'notes.ambiguities');

    return (
        <>
            <Head title={`${item ? item.key : title} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <div className="grid gap-3">
                    <RequirementTabs project={project.code} />
                    <p className="muted">{t(`notes.help_${kind}`)}</p>
                </div>
                <AssetBrowser
                    key={kind}
                    url={`/projects/${project.code}/${PAGES[kind]}`}
                    filters={filters}
                    tree={tree}
                    items={items}
                    project={project.code}
                    template="requirements"
                    canImport={can.import}
                    exportable
                    exportFormats={['xlsx', 'csv']}
                    create={
                        can.editRequirements && (
                            <CreateAssetButton
                                project={project.code}
                                kind={kind}
                                fields={assetFields(kind, t)}
                                modules={tree}
                                module={filters.module}
                            />
                        )
                    }
                    labels={{
                        item: t(`notes.${kind}`),
                        tree: t('notes.tree'),
                        group: '',
                        noGroup: '',
                        search: t(`notes.search_${kind}`),
                        empty: t(`notes.empty_${kind}`),
                    }}
                    summary={
                        waiting > 0 &&
                        ` · ${t('notes.waiting', { count: formatNumber(waiting, locale) })}`
                    }
                    columns={
                        isRisk
                            ? []
                            : [
                                  {
                                      id: 'status',
                                      sort: true,
                                      label: t('audit.field.status'),
                                      cell: (row) =>
                                          row.status && (
                                              <NoteStatusPill
                                                  status={row.status}
                                              />
                                          ),
                                  },
                                  {
                                      id: 'level',
                                      sort: true,
                                      sortFirst: 'desc',
                                      label: t('audit.field.level'),
                                      wide: true,
                                      cell: (row) => (
                                          <NoteLevelDot level={row.level} />
                                      ),
                                  },
                                  {
                                      id: 'assignee',
                                      empty: !usesAssignee,
                                      sort: true,
                                      label: t('notes.assignee'),
                                      wide: true,
                                      cell: (row) =>
                                          row.assignee && (
                                              <PersonLabel
                                                  person={row.assignee}
                                              />
                                          ),
                                  },
                              ]
                    }
                    filterKeys={isRisk ? [] : ['status', 'level', 'assignee']}
                    filterFields={(apply) => (
                        <>
                            <FilterSelect
                                id="f-status"
                                label={t('audit.field.status')}
                                value={filters.status}
                                options={['open', 'answered', 'skipped'].map(
                                    (value) => ({
                                        value,
                                        label: t(`audit.value.${value}`),
                                    }),
                                )}
                                onChange={(status) => apply({ status })}
                            />
                            <FilterSelect
                                id="f-level"
                                label={t('audit.field.level')}
                                value={filters.level}
                                options={[
                                    'high',
                                    'elevated',
                                    'medium',
                                    'low',
                                ].map((value) => ({
                                    value,
                                    label: t(`notes.level.${value}`),
                                }))}
                                onChange={(level) => apply({ level })}
                            />
                            <FilterSelect
                                id="f-assignee"
                                searchable
                                label={t('notes.assignee')}
                                value={filters.assignee}
                                options={[
                                    { value: 'me', label: t('tickets.me') },
                                    {
                                        value: 'none',
                                        label: t('notes.no_assignee'),
                                    },
                                    ...members.map((m) => personOption(m, t)),
                                ]}
                                onChange={(assignee) => apply({ assignee })}
                            />
                        </>
                    )}
                    detail={
                        item && (
                            <Detail
                                key={item.key}
                                project={project.code}
                                kind={kind}
                                item={item}
                                can={can}
                                modules={tree}
                                members={members}
                                closeUrl={assetUrl(project.code, PAGES[kind], {
                                    ...filters,
                                    open: '',
                                })}
                            />
                        )
                    }
                />
            </ProjectLayout>
        </>
    );
}

Notes.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
