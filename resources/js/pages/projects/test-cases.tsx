import Related from '@/components/related';
import type { RelatedGroup } from '@/components/related';
import { Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Check,
    Copy,
    Pencil,
    PencilLine,
    Send,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import StartJob from '@/components/agents/start-job';
import LatestBar from '@/components/runs/latest-bar';
import type { LatestCounts } from '@/components/runs/latest-bar';
import QuickRun from '@/components/runs/quick-run';
import AssetBrowser, {
    AssetDetail,
    assetUrl,
    ContentSection,
    ExtraSections,
    Fact,
} from '@/components/asset-browser';
import {
    AutomationLabel,
    DeprecatedPill,
    LevelDot,
    PlatformLabel,
    ReviewPill,
    Tags,
    levelIcon,
    platformIcon,
} from '@/components/asset-pills';
import { CaseActionPill, NeedsReviewPill } from '@/components/change-pills';
import TestCaseBulk from '@/components/assets/test-case-bulk';
import TestCaseDialog, {
    CreateCaseButton,
} from '@/components/assets/test-case-dialog';
import ConfirmDialog from '@/components/confirm-dialog';
import FilterSelect from '@/components/filter-select';
import MoreMenu from '@/components/more-menu';
import Markdown from '@/components/markdown';
import type { Paginated } from '@/components/pager';
import ReasonDialog from '@/components/reason-dialog';
import { CaseHistory } from '@/components/runs/run-item';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type {
    AssetFilters,
    AutomationValue,
    Level,
    Platform,
    ReviewStatus,
    TreeModule,
} from '@/types/asset';
import type { CaseAction } from '@/types/change';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { OUTCOMES } from '@/types/run';
import type { CaseRun } from '@/types/run';

type Row = {
    id: number;
    key: string;
    title: string | null;
    platform: Platform;
    priority: Level | null;
    automation: AutomationValue | null;
    tags: string[];
    review_status: ReviewStatus;
    deprecated: boolean;
    /** Có change request chờ xem lại test case này */
    flagged?: boolean;
};

type Item = Row & {
    pre_condition: string | null;
    steps: string | null;
    test_data: string | null;
    expected_result: string | null;
    /** Cột tài liệu có mà hệ thống chưa biết */
    extra: Record<string, string> | null;
    risk_level: Level | null;
    auto_type: string | null;
    round: string | null;
    version: number;
    review: {
        by: string | null;
        at: string | null;
        approved_version: number | null;
        note: string | null;
    } | null;
    source_file: string | null;
    updated_at: string | null;
    module: { prefix: string; name: string };
    group: { code: string | null; name: string | null } | null;
    requirements: {
        key: string;
        title: string | null;
        known: boolean;
        link: boolean;
    }[];
    related: RelatedGroup[];
    runs: CaseRun[];
    /** change request đang chờ xử lý test case này */
    changes: {
        id: number;
        code: string;
        title: string;
        action: CaseAction;
        reason: string | null;
    }[];
};

const LEVELS: Level[] = ['critical', 'high', 'medium', 'low'];
const FILTER_KEYS = [
    'platform',
    'priority',
    'risk',
    'automation',
    'round',
    'tag',
    'review',
    'state',
    'flag',
    'result',
    'milestone',
    'environment',
    'trend',
    'script',
    'linked',
    'req_id',
    'req_module',
    'suite',
];

const RESULTS = [...OUTCOMES, 'ran', 'untested'];
const TRENDS = [
    'new_fail',
    'repeated',
    'flip',
    'fail_once',
    'blocked',
    'shaky',
    'failing',
    'judged',
];

/** Bước kế tiếp của từng trạng thái review: nháp → đang review → đã duyệt, hoặc trả về nháp */
const NEXT_REVIEW: Record<ReviewStatus, ReviewStatus[]> = {
    draft: ['in_review', 'approved'],
    in_review: ['draft', 'approved'],
    approved: ['draft'],
};

function ReviewActions({ project, item }: { project: string; item: Item }) {
    const t = useT();
    const [returning, setReturning] = useState(false);
    const url = `/projects/${project}/test-cases/${item.key}/review`;

    return (
        <span className="flex flex-wrap gap-2">
            {NEXT_REVIEW[item.review_status].map((next) => (
                <Button
                    key={next}
                    size="sm"
                    variant={next === 'approved' ? 'success' : 'neutral'}
                    data-test={`review-${next}`}
                    data-tip={t(`assets.review.${next}_tip`)}
                    onClick={() =>
                        next === 'draft'
                            ? setReturning(true)
                            : router.patch(
                                  url,
                                  { review_status: next },
                                  { preserveScroll: true, preserveState: true },
                              )
                    }
                >
                    {next === 'approved' ? (
                        <Check />
                    ) : next === 'draft' ? (
                        <PencilLine />
                    ) : (
                        <Send />
                    )}
                    {t(
                        next === 'draft'
                            ? 'assets.review.return'
                            : `assets.review.${next}`,
                    )}
                </Button>
            ))}
            {returning && (
                <ReasonDialog
                    title={t('assets.review.return')}
                    description={t('assets.review.return_help')}
                    label={t('assets.review.note')}
                    confirm={t('assets.review.return')}
                    field="note"
                    data={{ review_status: 'draft' }}
                    method="patch"
                    maxLength={2000}
                    url={url}
                    onClose={() => setReturning(false)}
                />
            )}
        </span>
    );
}

/** Ai duyệt, duyệt bản nào; đã đổi từ khi duyệt; hay bị trả về vì sao */
function ReviewNote({ item }: { item: Item }) {
    const t = useT();
    const locale = useLocale();
    const { review: r, review_status: status } = item;

    if (!r) {
        return null;
    }

    const by = {
        name: r.by ?? '-',
        date: formatDateTime(r.at, locale),
        version: r.approved_version ?? '',
    };

    if (status === 'approved' && r.at) {
        return (
            <p className="muted" data-test="review-note">
                {t('assets.review.approved_by', by)}
            </p>
        );
    }

    const changed =
        status === 'in_review' &&
        r.approved_version !== null &&
        r.approved_version !== item.version;

    return changed || (status === 'draft' && r.note) ? (
        <div className="callout callout-amber" data-test="review-note">
            <TriangleAlert className="i" aria-hidden="true" />
            <div className="grid gap-1">
                <span>
                    {t(
                        changed
                            ? 'assets.review.changed'
                            : 'assets.review.returned',
                        by,
                    )}
                </span>
                {!changed && r.note && <Markdown inline text={r.note} />}
            </div>
        </div>
    ) : null;
}

type EditContext = {
    can: ProjectAbilities;
    modules: { prefix: string; name: string }[];
    tags: string[];
    requirements: { key: string; title: string | null }[];
};

/** Sửa, gắn / bỏ @Deprecated, xoá vào thùng rác */
function CaseActions({
    project,
    item,
    edit,
}: {
    project: string;
    item: Item;
    edit: EditContext;
}) {
    const t = useT();
    const [removing, setRemoving] = useState(false);
    const url = `/projects/${project}/test-cases/${item.key}`;

    return (
        <>
            {edit.can.manageRuns && !item.deprecated && (
                <QuickRun project={project} keys={[item.key]} test="run-case" />
            )}
            {edit.can.editTestCases && (
                <>
                    <TestCaseDialog
                        project={project}
                        item={item}
                        modules={edit.modules}
                        module={item.module.prefix}
                        tags={edit.tags}
                        requirements={edit.requirements}
                        trigger={
                            <Button
                                variant="outline"
                                size="sm"
                                data-test="edit-case"
                            >
                                <Pencil />
                                {t('common.edit')}
                            </Button>
                        }
                    />
                    <TestCaseDialog
                        project={project}
                        item={null}
                        copyOf={item}
                        modules={edit.modules}
                        module={item.module.prefix}
                        tags={edit.tags}
                        requirements={edit.requirements}
                        trigger={
                            <Button
                                variant="outline"
                                size="sm"
                                data-test="copy-case"
                            >
                                <Copy />
                                {t('assets.copy')}
                            </Button>
                        }
                    />
                </>
            )}
            {(edit.can.editTestCases || edit.can.deleteTestCases) && (
                <MoreMenu test="case-menu" size="icon-sm">
                    {edit.can.editTestCases && (
                        <DropdownMenuItem
                            data-test="deprecate-case"
                            onSelect={() =>
                                router.patch(
                                    `${url}/deprecate`,
                                    { deprecated: !item.deprecated },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                        onError: (e) => toast.error(e.form),
                                    },
                                )
                            }
                        >
                            {item.deprecated ? <ArchiveRestore /> : <Archive />}
                            {t(
                                item.deprecated
                                    ? 'assets.undeprecate'
                                    : 'assets.deprecate',
                            )}
                        </DropdownMenuItem>
                    )}
                    {edit.can.deleteTestCases && (
                        <DropdownMenuItem
                            variant="destructive"
                            data-test="delete-case"
                            onSelect={() => setRemoving(true)}
                        >
                            <Trash2 />
                            {t('common.delete')}
                        </DropdownMenuItem>
                    )}
                </MoreMenu>
            )}
            {removing && (
                <ConfirmDialog
                    title={t('assets.case_delete', { key: item.key })}
                    description={t('assets.case_delete_help')}
                    confirm={t('common.delete')}
                    onClose={() => setRemoving(false)}
                    onConfirm={() =>
                        router.delete(url, {
                            preserveScroll: true,
                            // test case đã chạy, có bug: server nói rõ vì sao và gợi ý Deprecated
                            onError: (e) => toast.error(e.form),
                            onFinish: () => setRemoving(false),
                        })
                    }
                />
            )}
        </>
    );
}

function Detail({
    project,
    item,
    canReview,
    closeUrl,
    edit,
}: {
    project: string;
    item: Item;
    canReview: boolean;
    closeUrl: string;
    edit: EditContext;
}) {
    const t = useT();
    const locale = useLocale();
    const editable =
        edit.can.editTestCases ||
        edit.can.deleteTestCases ||
        edit.can.manageRuns;

    return (
        <AssetDetail
            project={project}
            type="test_case"
            item={item}
            closeUrl={closeUrl}
            actions={
                editable && (
                    <CaseActions project={project} item={item} edit={edit} />
                )
            }
            badges={
                <>
                    {item.deprecated && <DeprecatedPill />}
                    {item.changes.length > 0 && <NeedsReviewPill />}
                    <ReviewPill status={item.review_status} />
                    {canReview && (
                        <ReviewActions project={project} item={item} />
                    )}
                </>
            }
        >
            <ReviewNote item={item} />
            {item.changes.map((c) => (
                <div key={c.id} className="callout callout-amber">
                    <div className="grid gap-1">
                        <span className="flex flex-wrap items-center gap-2">
                            <CaseActionPill action={c.action} />
                            <Link
                                className="text-link"
                                href={`/projects/${project}/requirements/change-requests/${c.id}`}
                            >
                                {c.code} · {c.title}
                            </Link>
                        </span>
                        {c.reason && <Markdown inline text={c.reason} />}
                    </div>
                </div>
            ))}
            <dl className="facts">
                <Fact label="Requirement" wide>
                    {item.requirements.length === 0 && '-'}
                    <ul className="grid gap-1">
                        {item.requirements.map((r) => (
                            <li
                                key={r.key}
                                className="flex flex-wrap items-baseline gap-2"
                            >
                                {r.link ? (
                                    <Link
                                        className="text-link font-mono"
                                        href={assetUrl(
                                            project,
                                            'requirements',
                                            { open: r.key },
                                        )}
                                    >
                                        {r.key}
                                    </Link>
                                ) : (
                                    <span className="font-mono">{r.key}</span>
                                )}
                                {r.title && <Markdown inline text={r.title} />}
                                {!r.known && (
                                    <span className="text-[var(--block)]">
                                        {t('assets.req_missing')}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </Fact>
                <Fact label="Priority">
                    <LevelDot level={item.priority} />
                </Fact>
                <Fact label="Risk Level">
                    <LevelDot level={item.risk_level} />
                </Fact>
                <Fact label={t('audit.field.platform')}>
                    <PlatformLabel platform={item.platform} />
                </Fact>
                <Fact label="Automation">
                    <span className="flex flex-wrap items-center gap-x-2">
                        <AutomationLabel value={item.automation} />
                        {item.auto_type && <span>· {item.auto_type}</span>}
                    </span>
                </Fact>
                <Fact label={t('audit.field.round')}>{item.round ?? '-'}</Fact>
                <Fact label={t('assets.module')}>
                    <Link
                        className="text-link"
                        href={assetUrl(project, 'test-cases', {
                            module: item.module.prefix,
                        })}
                    >
                        {item.module.name}
                    </Link>
                </Fact>
                {item.group && (
                    <Fact label={t('assets.group')} wide>
                        {[item.group.code, item.group.name]
                            .filter(Boolean)
                            .join(' · ')}
                    </Fact>
                )}
                <Fact label="Tags" wide>
                    <Tags tags={item.tags} />
                </Fact>
            </dl>
            <Related groups={item.related} />
            <ContentSection
                label={t('audit.field.pre_condition')}
                text={item.pre_condition}
            />
            <ContentSection label={t('audit.field.steps')} text={item.steps} />
            <ContentSection
                label={t('audit.field.test_data')}
                text={item.test_data}
            />
            <ContentSection
                label={t('audit.field.expected_result')}
                text={item.expected_result}
            />
            <ExtraSections extra={item.extra} />
            {item.runs.length > 0 && (
                <CaseHistory
                    project={project}
                    items={item.runs}
                    open={item.key}
                />
            )}
            <dl className="facts border-t border-[var(--border)] pt-4">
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

export default function TestCases({
    project,
    can,
    filters,
    scopes,
    tree,
    tags,
    items,
    item,
    canReview,
    requirementOptions,
    latest,
    usesAutomation,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    filters: AssetFilters;
    scopes: {
        milestones: { value: string; label: string }[];
        environments: string[];
        suites: { value: string; label: string }[];
        requirements: string[];
    };
    tree: TreeModule[];
    tags: string[];
    items: Paginated<Row>;
    item: Item | null;
    canReview: boolean;
    requirementOptions: { key: string; title: string | null }[];
    latest: LatestCounts | null;
    /** Dự án có test case nào ghi Automation chưa */
    usesAutomation: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const edit: EditContext = {
        can,
        modules: tree.map(({ prefix, name }) => ({ prefix, name })),
        tags,
        requirements: requirementOptions,
    };
    const url = `/projects/${project.code}/test-cases`;
    const named = (values: string[], prefix: string) =>
        values.map((value) => ({ value, label: t(`${prefix}.${value}`) }));
    const same = (values: string[]) =>
        values.map((value) => ({ value, label: value }));

    return (
        <>
            <Head
                title={`${item ? item.key : t('projects.tab.test_cases')} · ${project.code}`}
            />
            <ProjectLayout project={project} can={can}>
                <AssetBrowser
                    quick={
                        latest && (
                            <LatestBar
                                project={project.code}
                                latest={latest}
                                value={filters.result}
                                canRun={can.manageRuns}
                                href={(result) =>
                                    assetUrl(project.code, 'test-cases', {
                                        ...filters,
                                        result,
                                        open: '',
                                    })
                                }
                            />
                        )
                    }
                    url={url}
                    filters={filters}
                    tree={tree}
                    items={items}
                    project={project.code}
                    template="test_cases"
                    exportable
                    canImport={can.import}
                    bulk={
                        can.editTestCases ||
                        can.deleteTestCases ||
                        can.manageRuns ||
                        canReview
                            ? {
                                  selected: (count) =>
                                      t('assets.bulk.selected', {
                                          count: formatNumber(count, locale),
                                      }),
                                  actions: (keys, clear) => (
                                      <TestCaseBulk
                                          project={project.code}
                                          url={url}
                                          keys={keys}
                                          tags={tags}
                                          can={can}
                                          canReview={canReview}
                                          onDone={clear}
                                      />
                                  ),
                              }
                            : undefined
                    }
                    create={
                        <>
                            {can.runJobs && filters.module !== '' && (
                                <StartJob
                                    project={project.code}
                                    target={{
                                        module: filters.module,
                                        platform: filters.platform as
                                            | Platform
                                            | '',
                                    }}
                                    name={filters.module}
                                    help={t('jobs.start_module_help')}
                                    label={t('jobs.review')}
                                    variant="outline"
                                    workflow="review-testcases"
                                />
                            )}
                            {can.editTestCases && (
                                <CreateCaseButton
                                    project={project.code}
                                    modules={edit.modules}
                                    module={filters.module}
                                    tags={tags}
                                    requirements={requirementOptions}
                                />
                            )}
                        </>
                    }
                    labels={{
                        item: 'Test case',
                        tree: t('assets.tree_groups'),
                        group: t('assets.group'),
                        noGroup: t('assets.no_group'),
                        search: t('assets.search_test_cases'),
                        empty: t('assets.empty_test_cases'),
                    }}
                    columns={[
                        {
                            id: 'priority',
                            sort: true,
                            sortFirst: 'desc',
                            label: 'Priority',
                            cell: (row) => <LevelDot level={row.priority} />,
                        },
                        {
                            id: 'platform',
                            sort: true,
                            label: t('audit.field.platform'),
                            wide: true,
                            cell: (row) => (
                                <PlatformLabel platform={row.platform} />
                            ),
                        },
                        {
                            id: 'automation',
                            empty: !usesAutomation,
                            sort: true,
                            sortFirst: 'desc',
                            label: 'Automation',
                            wide: true,
                            cell: (row) => (
                                <AutomationLabel value={row.automation} />
                            ),
                        },
                        {
                            id: 'tags',
                            label: 'Tags',
                            wide: true,
                            wideOnly: true,
                            cell: (row) => (
                                <div className="min-w-[260px]">
                                    <Tags tags={row.tags} />
                                </div>
                            ),
                        },
                    ]}
                    badges={(row) => (
                        <>
                            {row.deprecated && <DeprecatedPill />}
                            {row.flagged && <NeedsReviewPill />}
                        </>
                    )}
                    filterKeys={FILTER_KEYS}
                    filterFields={(apply) => (
                        <>
                            <FilterSelect
                                id="f-platform"
                                label={t('audit.field.platform')}
                                value={filters.platform}
                                options={named(
                                    ['web', 'mobile', 'api'],
                                    'assets.platform',
                                ).map((o) => ({
                                    ...o,
                                    icon: platformIcon(o.value),
                                }))}
                                onChange={(platform) => apply({ platform })}
                            />
                            <FilterSelect
                                id="f-priority"
                                label="Priority"
                                value={filters.priority}
                                options={LEVELS.map((value) => ({
                                    value,
                                    label: t(`assets.level.${value}`),
                                    icon: levelIcon(value),
                                }))}
                                onChange={(priority) => apply({ priority })}
                            />
                            <FilterSelect
                                id="f-risk"
                                label="Risk Level"
                                value={filters.risk}
                                options={[
                                    ...LEVELS.map((value) => ({
                                        value,
                                        label: t(`assets.level.${value}`),
                                        icon: levelIcon(value),
                                    })),
                                    {
                                        value: 'serious',
                                        label: t('assets.risk_serious'),
                                    },
                                ]}
                                onChange={(risk) => apply({ risk })}
                            />
                            <FilterSelect
                                id="f-automation"
                                label="Automation"
                                value={filters.automation}
                                options={named(
                                    ['yes', 'partial', 'no'],
                                    'assets.automation',
                                )}
                                onChange={(automation) => apply({ automation })}
                            />
                            <FilterSelect
                                id="f-round"
                                label={t('audit.field.round')}
                                value={filters.round}
                                options={same(['V1', 'V2', 'V3', 'V4'])}
                                onChange={(round) => apply({ round })}
                            />
                            <FilterSelect
                                id="f-tag"
                                searchable
                                label="Tag"
                                value={filters.tag}
                                options={same(tags)}
                                onChange={(tag) => apply({ tag })}
                            />
                            <FilterSelect
                                id="f-review"
                                label={t('audit.field.review_status')}
                                value={filters.review}
                                options={named(
                                    ['draft', 'in_review', 'approved'],
                                    'audit.value',
                                )}
                                onChange={(review) => apply({ review })}
                            />
                            <FilterSelect
                                id="f-state"
                                label={t('audit.field.status')}
                                value={filters.state}
                                options={named(
                                    ['active', 'deprecated'],
                                    'audit.value',
                                )}
                                onChange={(state) => apply({ state })}
                            />
                            <FilterSelect
                                id="f-flag"
                                label={t('assets.flag')}
                                value={filters.flag}
                                options={[
                                    {
                                        value: 'review',
                                        label: t('changes.needs_review'),
                                    },
                                ]}
                                onChange={(flag) => apply({ flag })}
                            />
                            <FilterSelect
                                id="f-result"
                                label={t('runs.last_result')}
                                value={filters.result}
                                options={named(RESULTS, 'runs.outcome')}
                                onChange={(result) => apply({ result })}
                            />
                            {(scopes.milestones.length > 0 ||
                                filters.milestone !== '') && (
                                <FilterSelect
                                    id="f-milestone"
                                    searchable
                                    label={t('assets.result_milestone')}
                                    value={filters.milestone}
                                    options={scopes.milestones}
                                    onChange={(milestone) =>
                                        apply({ milestone })
                                    }
                                />
                            )}
                            {(scopes.environments.length > 0 ||
                                filters.environment !== '') && (
                                <FilterSelect
                                    id="f-environment"
                                    searchable
                                    label={t('assets.result_environment')}
                                    value={filters.environment}
                                    options={same(scopes.environments)}
                                    onChange={(environment) =>
                                        apply({ environment })
                                    }
                                />
                            )}
                            <FilterSelect
                                id="f-trend"
                                searchable
                                label={t('assets.trend')}
                                value={filters.trend}
                                options={named(TRENDS, 'assets.trend')}
                                onChange={(trend) => apply({ trend })}
                            />
                            <FilterSelect
                                id="f-script"
                                label={t('assets.script')}
                                value={filters.script}
                                options={named(['yes', 'no'], 'assets.script')}
                                onChange={(script) => apply({ script })}
                            />
                            <FilterSelect
                                id="f-linked"
                                label={t('assets.linked')}
                                value={filters.linked}
                                options={named(['yes', 'no'], 'assets.linked')}
                                onChange={(linked) => apply({ linked })}
                            />
                            {scopes.requirements.length > 0 && (
                                <FilterSelect
                                    id="f-req"
                                    searchable
                                    label="REQ ID"
                                    value={filters.req_id}
                                    options={same(scopes.requirements)}
                                    onChange={(req_id) => apply({ req_id })}
                                />
                            )}
                            <FilterSelect
                                id="f-req-module"
                                searchable
                                label={t('assets.req_module')}
                                value={filters.req_module}
                                options={edit.modules.map((m) => ({
                                    value: m.prefix,
                                    label: `${m.prefix} · ${m.name}`,
                                }))}
                                onChange={(req_module) => apply({ req_module })}
                            />
                            {scopes.suites.length > 0 && (
                                <FilterSelect
                                    id="f-suite"
                                    searchable
                                    label={t('audit.type.test_suite')}
                                    value={filters.suite}
                                    options={scopes.suites}
                                    onChange={(suite) => apply({ suite })}
                                />
                            )}
                        </>
                    )}
                    detail={
                        item && (
                            <Detail
                                key={item.key}
                                project={project.code}
                                item={item}
                                canReview={canReview}
                                edit={edit}
                                closeUrl={assetUrl(project.code, 'test-cases', {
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

TestCases.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
