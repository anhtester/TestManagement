import Related from '@/components/related';
import type { RelatedGroup } from '@/components/related';
import { Head, Link, router } from '@inertiajs/react';
import { Bookmark, CircleDot, Trash2, TriangleAlert } from 'lucide-react';
import BulkActions from '@/components/bulk-actions';
import type { BulkAction } from '@/components/bulk-actions';
import AssetBrowser, {
    AssetDetail,
    assetUrl,
    ContentSection,
    ExtraSections,
    Fact,
} from '@/components/asset-browser';
import {
    DeprecatedPill,
    LevelDot,
    PlatformLabel,
    RequirementStatusPill,
    platformIcon,
} from '@/components/asset-pills';
import FilterSelect from '@/components/filter-select';
import Markdown from '@/components/markdown';
import type { Paginated } from '@/components/pager';
import {
    AssetActions,
    assetFields,
    CreateAssetButton,
} from '@/components/assets/asset-form-dialog';
import RequirementTabs from '@/components/requirement-tabs';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type {
    AssetFilters,
    Level,
    Platform,
    RequirementStatus,
    StoryRef,
    TreeModule,
} from '@/types/asset';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Row = {
    id: number;
    key: string;
    title: string | null;
    status: RequirementStatus;
    platforms: Platform[];
    test_cases: number;
};

type LinkedCase = {
    key: string;
    title: string | null;
    priority: Level | null;
    platform: Platform;
    deprecated: boolean;
};

type Item = Omit<Row, 'test_cases'> & {
    description: string | null;
    acceptance_criteria: string | null;
    status_note: string | null;
    source: string | null;
    /** Cột tài liệu có mà hệ thống chưa biết */
    extra: Record<string, string> | null;
    version: number;
    source_file: string | null;
    updated_at: string | null;
    module: { prefix: string; name: string };
    story: StoryRef | null;
    related: RelatedGroup[];
    /** null: vai trò không được xem test case */
    test_cases: LinkedCase[] | null;
};

function NoTestCase() {
    const t = useT();

    return (
        <span className="pill pill-no-dot pill-amber">
            <TriangleAlert className="size-4 shrink-0" aria-hidden="true" />
            {t('assets.not_covered')}
        </span>
    );
}

function Platforms({ platforms }: { platforms: Platform[] }) {
    return platforms.length ? (
        <span className="flex flex-wrap gap-x-4 gap-y-1">
            {platforms.map((p) => (
                <PlatformLabel key={p} platform={p} />
            ))}
        </span>
    ) : (
        <span className="text-[var(--muted)]">-</span>
    );
}

/** Gắn requirement vào User Story; chọn là lưu ngay */
function StorySelect({
    project,
    item,
    stories,
}: {
    project: string;
    item: Item;
    stories: StoryRef[];
}) {
    const t = useT();

    return (
        <div className="field">
            <Label htmlFor="req-story">{t('assets.story_edit')}</Label>
            <Combobox
                id="req-story"
                searchable
                value={item.story ? String(item.story.id) : ''}
                options={[
                    { value: '', label: t('assets.no_story') },
                    ...stories.map((s) => ({
                        value: String(s.id),
                        label: [s.code, s.title].filter(Boolean).join(' · '),
                    })),
                ]}
                onChange={(id) =>
                    router.patch(
                        `/projects/${project}/requirements/${item.key}/story`,
                        { story_id: id === '' ? null : Number(id) },
                        { preserveScroll: true, preserveState: true },
                    )
                }
            />
            <p className="help">{t('assets.story_help')}</p>
        </div>
    );
}

function Detail({
    project,
    item,
    stories,
    closeUrl,
    can,
    modules,
}: {
    project: string;
    item: Item;
    /** null: không được sửa */
    stories: StoryRef[] | null;
    closeUrl: string;
    can: ProjectAbilities;
    modules: { prefix: string; name: string }[];
}) {
    const t = useT();
    const locale = useLocale();
    const editable = can.editRequirements || can.deleteRequirements;

    return (
        <AssetDetail
            project={project}
            type="requirement"
            item={item}
            closeUrl={closeUrl}
            badges={<RequirementStatusPill status={item.status} />}
            actions={
                editable && (
                    <AssetActions
                        project={project}
                        kind="requirement"
                        fields={assetFields('requirement', t)}
                        modules={modules}
                        module={item.module.prefix}
                        canEdit={can.editRequirements}
                        canDelete={can.deleteRequirements}
                        item={{
                            key: item.key,
                            version: item.version,
                            values: item,
                        }}
                    />
                )
            }
        >
            {stories && (
                <StorySelect project={project} item={item} stories={stories} />
            )}
            <dl className="facts">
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
                <Fact label={t('audit.field.platforms')}>
                    <Platforms platforms={item.platforms} />
                </Fact>
            </dl>
            <Related groups={item.related} />
            <ContentSection
                label={t('audit.field.description')}
                text={item.description}
            />
            <ContentSection
                label={t('audit.field.acceptance_criteria')}
                text={item.acceptance_criteria}
            />
            {item.test_cases && (
                <section className="grid gap-2">
                    <h3 className="text-base font-semibold text-[var(--muted)]">
                        {t('assets.linked_test_cases', {
                            count: item.test_cases.length,
                        })}
                    </h3>
                    {item.test_cases.length === 0 && (
                        <span>
                            <NoTestCase />
                        </span>
                    )}
                    <ul className="grid gap-3">
                        {item.test_cases.map((c) => (
                            <li key={c.key} className="grid gap-1">
                                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <Link
                                        className="text-link font-mono"
                                        href={assetUrl(project, 'test-cases', {
                                            open: c.key,
                                        })}
                                    >
                                        {c.key}
                                    </Link>
                                    <LevelDot level={c.priority} />
                                    <PlatformLabel platform={c.platform} />
                                    {c.deprecated && <DeprecatedPill />}
                                </span>
                                <Markdown inline text={c.title} />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <div className="grid gap-5 border-t border-[var(--border)] pt-4">
                <ContentSection
                    label={t('audit.field.source')}
                    text={item.source}
                />
                <ContentSection
                    label={t('audit.field.status_note')}
                    text={item.status_note}
                />
                <ExtraSections extra={item.extra} />
                <dl className="facts">
                    <Fact label={t('assets.updated_at')}>
                        {formatDateTime(item.updated_at, locale)}
                    </Fact>
                    {item.source_file && (
                        <Fact label={t('assets.source_file')} wide>
                            {item.source_file}
                        </Fact>
                    )}
                </dl>
            </div>
        </AssetDetail>
    );
}

/** Sửa hàng loạt requirement đã tích (đợt 4): trạng thái và xoá thành một lô hoàn tác được; gắn Story */
function RequirementBulk({
    url,
    keys,
    can,
    stories,
    onDone,
}: {
    url: string;
    keys: string[];
    can: ProjectAbilities;
    stories: StoryRef[] | null;
    onDone: () => void;
}) {
    const t = useT();
    const count = formatNumber(keys.length, useLocale());
    const actions: BulkAction[] = [];

    if (can.editRequirements) {
        actions.push({
            value: 'status',
            direct: true,
            icon: <CircleDot />,
            label: t('assets.bulk.action.status'),
            input: 'select',
            placeholder: t('audit.field.status'),
            options: ['active', 'changed', 'deprecated', 'unverified'].map(
                (v) => ({ value: v, label: t(`audit.value.${v}`) }),
            ),
        });

        if (stories) {
            actions.push({
                value: 'story',
                direct: true,
                icon: <Bookmark />,
                label: t('assets.bulk.action.story'),
                input: 'select',
                optional: true,
                placeholder: 'Story',
                options: stories.map((st) => ({
                    value: String(st.id),
                    label: `${st.code} · ${st.title}`,
                })),
            });
        }
    }

    if (can.deleteRequirements) {
        actions.push({
            value: 'delete',
            direct: true,
            icon: <Trash2 />,
            label: t('assets.bulk.action.delete'),
            danger: true,
            confirm: t('assets.bulk.confirm.delete_requirements', { count }),
        });
    }

    return (
        <BulkActions url={url} keys={keys} actions={actions} onDone={onDone} />
    );
}

export default function Requirements({
    project,
    can,
    filters,
    tree,
    coverage,
    items,
    item,
    stories,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    filters: AssetFilters;
    tree: TreeModule[];
    coverage: { total: number; covered: number };
    items: Paginated<Row>;
    item: Item | null;
    stories: StoryRef[] | null;
}) {
    const t = useT();
    const locale = useLocale();
    const url = `/projects/${project.code}/requirements`;

    return (
        <>
            <Head
                title={`${item ? item.key : t('projects.tab.requirements')} · ${project.code}`}
            />
            <ProjectLayout project={project} can={can}>
                <RequirementTabs project={project.code} />
                <AssetBrowser
                    url={url}
                    filters={filters}
                    tree={tree}
                    items={items}
                    project={project.code}
                    template="requirements"
                    exportable
                    canImport={can.import}
                    bulk={
                        can.editRequirements || can.deleteRequirements
                            ? {
                                  selected: (count) =>
                                      t('assets.bulk.selected_requirements', {
                                          count: formatNumber(count, locale),
                                      }),
                                  actions: (keys, clear) => (
                                      <RequirementBulk
                                          url={`${url}/bulk`}
                                          keys={keys}
                                          can={can}
                                          stories={stories}
                                          onDone={clear}
                                      />
                                  ),
                              }
                            : undefined
                    }
                    create={
                        can.editRequirements && (
                            <CreateAssetButton
                                project={project.code}
                                kind="requirement"
                                fields={assetFields('requirement', t)}
                                modules={tree}
                                module={filters.module}
                            />
                        )
                    }
                    labels={{
                        item: 'Requirement',
                        tree: t('assets.tree_stories'),
                        group: t('audit.field.story_id'),
                        noGroup: t('assets.no_story'),
                        search: t('assets.search_requirements'),
                        empty: t('assets.empty_requirements'),
                    }}
                    summary={
                        coverage.total > 0 &&
                        ` · ${t('assets.coverage', {
                            covered: formatNumber(coverage.covered, locale),
                            total: formatNumber(coverage.total, locale),
                        })}`
                    }
                    columns={[
                        {
                            id: 'status',
                            sort: true,
                            label: t('audit.field.status'),
                            cell: (row) => (
                                <RequirementStatusPill status={row.status} />
                            ),
                        },
                        {
                            id: 'test_cases',
                            sort: true,
                            sortFirst: 'desc',
                            label: 'Test case',
                            wide: true,
                            cell: (row) =>
                                row.test_cases > 0 ? (
                                    <Link
                                        className="text-link"
                                        aria-label={t(
                                            'assets.linked_test_cases',
                                            { count: row.test_cases },
                                        )}
                                        href={assetUrl(
                                            project.code,
                                            'test-cases',
                                            // cột này không đếm test case Deprecated
                                            {
                                                req_id: row.key,
                                                state: 'active',
                                            },
                                        )}
                                    >
                                        {formatNumber(row.test_cases, locale)}
                                    </Link>
                                ) : (
                                    <NoTestCase />
                                ),
                        },
                        {
                            id: 'platforms',
                            label: t('audit.field.platforms'),
                            className: '2xl:min-w-[230px]',
                            wide: true,
                            cell: (row) => (
                                <Platforms platforms={row.platforms} />
                            ),
                        },
                    ]}
                    filterKeys={['status', 'platform', 'covered']}
                    filterFields={(apply) => (
                        <>
                            <FilterSelect
                                id="f-status"
                                label={t('audit.field.status')}
                                value={filters.status}
                                options={[
                                    'active',
                                    'changed',
                                    'unverified',
                                    'deprecated',
                                ].map((value) => ({
                                    value,
                                    label: t(`audit.value.${value}`),
                                }))}
                                onChange={(status) => apply({ status })}
                            />
                            <FilterSelect
                                id="f-platform"
                                label={t('audit.field.platforms')}
                                value={filters.platform}
                                options={['web', 'mobile', 'api'].map(
                                    (value) => ({
                                        value,
                                        label: t(`assets.platform.${value}`),
                                        icon: platformIcon(value),
                                    }),
                                )}
                                onChange={(platform) => apply({ platform })}
                            />
                            <FilterSelect
                                id="f-covered"
                                label="Test case"
                                value={filters.covered}
                                options={[
                                    {
                                        value: 'yes',
                                        label: t('assets.covered'),
                                    },
                                    {
                                        value: 'no',
                                        label: t('assets.not_covered'),
                                    },
                                ]}
                                onChange={(covered) => apply({ covered })}
                            />
                        </>
                    )}
                    detail={
                        item && (
                            <Detail
                                key={item.key}
                                project={project.code}
                                item={item}
                                stories={stories}
                                can={can}
                                modules={tree}
                                closeUrl={assetUrl(
                                    project.code,
                                    'requirements',
                                    { ...filters, open: '' },
                                )}
                            />
                        )
                    }
                />
            </ProjectLayout>
        </>
    );
}

Requirements.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
