import { Head, Link, router } from '@inertiajs/react';
import {
    CirclePlay,
    Copy,
    ListChecks,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import NumberLink from '@/components/number-link';
import { PlatformLabel, platformIcon } from '@/components/asset-pills';
import ConfirmDialog from '@/components/confirm-dialog';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import ColumnMenu from '@/components/column-menu';
import { OutcomeLegend, ResultBar } from '@/components/runs/pills';
import QuickRun from '@/components/runs/quick-run';
import SubTabs from '@/components/sub-tabs';
import { Button } from '@/components/ui/button';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { planPages } from '@/lib/project-tabs';
import { matches } from '@/lib/search';
import type { Platform } from '@/types/asset';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { RunStats } from '@/types/run';

type Suite = {
    id: number;
    name: string;
    description: string | null;
    platform: Platform;
    creator: string | null;
    updated_at: string | null;
    stats: RunStats;
    deprecated: number;
};

/** Bộ test lưu sẵn: chọn test case một lần, tạo lần chạy nhiều lần */
export default function SuiteIndex({
    project,
    can,
    suites,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    suites: Suite[];
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const base = `${root}/plans/suites`;
    const [q, setQ] = useState('');
    const [platform, setPlatform] = useState('');
    const [deleting, setDeleting] = useState<Suite | null>(null);
    const shown = suites.filter(
        (s) =>
            (platform === '' || s.platform === platform) &&
            matches(q, s.name, s.description),
    );
    const columns = useColumns<Suite>('suites', [
        {
            id: 'suite',
            sort: (s) => s.name,
            label: t('audit.type.test_suite'),
            headClass: 'w-[40%]',
            cell: (s) => (
                <span className="grid gap-1">
                    <strong className="[overflow-wrap:anywhere]">
                        {s.name}
                    </strong>
                    {s.description && (
                        <span className="text-[var(--muted)]">
                            {s.description}
                        </span>
                    )}
                    {s.deprecated > 0 && (
                        <span className="text-[var(--block)]">
                            {t('suites.deprecated', { count: s.deprecated })}
                        </span>
                    )}
                </span>
            ),
        },
        {
            id: 'result',
            sort: (s) => {
                const judged = s.stats.pass + s.stats.fail + s.stats.blocked;

                return judged ? s.stats.pass / judged : null;
            },
            label: t('runs.last_result'),
            headClass: 'w-[22%]',
            cell: (s) => (
                <span className="grid gap-2">
                    <ResultBar stats={s.stats} />
                    <OutcomeLegend
                        stats={s.stats}
                        href={(result) =>
                            `${root}/test-cases?suite=${s.id}&result=${result}`
                        }
                    />
                </span>
            ),
        },
        {
            id: 'count',
            sort: (s) => s.stats.total,
            sortFirst: 'desc',
            label: t('projects.stat.test_cases'),
            className: 'text-right',
            cell: (s) => (
                <NumberLink
                    href={`${root}/test-cases?suite=${s.id}&state=active`}
                >
                    {formatNumber(s.stats.total, locale)}
                </NumberLink>
            ),
        },
        {
            id: 'platform',
            sort: (s) => s.platform,
            label: t('audit.field.platform'),
            cell: (s) => <PlatformLabel platform={s.platform} />,
        },
        {
            id: 'updated',
            sort: (s) => s.updated_at,
            sortFirst: 'desc',
            label: t('suites.updated'),
            wideOnly: true,
            className: 'whitespace-nowrap',
            cell: (s) =>
                s.updated_at ? formatDate(s.updated_at, locale) : '-',
        },
        {
            id: 'actions',
            label: t('common.actions'),
            cell: (s) => (
                <span className="flex gap-2">
                    {can.manageRuns && s.stats.total > 0 && (
                        <QuickRun
                            project={project.code}
                            suite={s}
                            test={`ai-suite-${s.id}`}
                        />
                    )}
                    {can.manageRuns && s.stats.total > 0 && (
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={`${root}/runs/new?suite=${s.id}`}
                                data-test={`run-suite-${s.id}`}
                            >
                                <CirclePlay />
                                {t('suites.run')}
                            </Link>
                        </Button>
                    )}
                    {can.managePlans && (
                        <>
                            <Button variant="ghost" size="icon-sm" asChild>
                                <Link
                                    href={`${base}/${s.id}/edit`}
                                    aria-label={t('suites.edit')}
                                >
                                    <Pencil />
                                </Link>
                            </Button>
                            <Button variant="ghost" size="icon-sm" asChild>
                                <Link
                                    href={`${base}/new?copy=${s.id}`}
                                    aria-label={t('suites.duplicate', {
                                        name: s.name,
                                    })}
                                    data-tip={t('suites.duplicate', {
                                        name: s.name,
                                    })}
                                    data-test={`copy-suite-${s.id}`}
                                >
                                    <Copy />
                                </Link>
                            </Button>
                            <Button
                                variant="ghost-danger"
                                size="icon-sm"
                                aria-label={t('common.delete')}
                                onClick={() => setDeleting(s)}
                            >
                                <Trash2 />
                            </Button>
                        </>
                    )}
                </span>
            ),
        },
    ]);
    const create = can.managePlans && (
        <Button asChild>
            <Link href={`${base}/new`} data-test="new-suite">
                <Plus />
                {t('suites.create')}
            </Link>
        </Button>
    );

    return (
        <>
            <Head title={`${t('suites.title')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={planPages(project.code)}
                    label={t('plans.nav')}
                />
                {suites.length === 0 ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-teal"
                                aria-hidden="true"
                            >
                                <ListChecks />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('suites.empty')}
                            </strong>
                            <span>{t('suites.empty_help')}</span>
                            {create}
                        </div>
                    </section>
                ) : (
                    <section className="card grid gap-4">
                        <FilterBar
                            id="suites"
                            search={{
                                id: 'suite-q',
                                value: q,
                                placeholder: t('suites.search'),
                                onChange: setQ,
                            }}
                            active={platform === '' ? 0 : 1}
                            onClear={
                                q !== '' || platform !== ''
                                    ? () => {
                                          setQ('');
                                          setPlatform('');
                                      }
                                    : undefined
                            }
                            end={
                                <>
                                    <ColumnMenu columns={columns} />
                                    {create}
                                </>
                            }
                        >
                            <FilterSelect
                                id="suite-platform"
                                label={t('audit.field.platform')}
                                value={platform}
                                options={['web', 'mobile', 'api'].map(
                                    (value) => ({
                                        value,
                                        label: t(`assets.platform.${value}`),
                                        icon: platformIcon(value),
                                    }),
                                )}
                                onChange={setPlatform}
                            />
                        </FilterBar>
                        {shown.length === 0 ? (
                            <div className="empty">{t('assets.no_match')}</div>
                        ) : (
                            <DataTable
                                columns={columns}
                                rows={shown}
                                minWidth={1120}
                            />
                        )}
                    </section>
                )}
            </ProjectLayout>
            {deleting && (
                <ConfirmDialog
                    title={t('plans.delete_title', { name: deleting.name })}
                    description={t('suites.delete_help')}
                    confirm={t('common.delete')}
                    onClose={() => setDeleting(null)}
                    onConfirm={() =>
                        router.delete(`${base}/${deleting.id}`, {
                            onFinish: () => setDeleting(null),
                        })
                    }
                />
            )}
        </>
    );
}

SuiteIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
