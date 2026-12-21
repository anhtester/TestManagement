import { Head, Link, router } from '@inertiajs/react';
import { CirclePlay, FileInput, FilterX, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import CodeText from '@/components/code-text';
import { PlatformLabel } from '@/components/asset-pills';
import FilterSelect from '@/components/filter-select';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import {
    AgentPill,
    OutcomeLegend,
    ResultBar,
    RunStatusPill,
} from '@/components/runs/pills';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Run, RunStats } from '@/types/run';
import type { ModuleRef } from '@/types/ticket';

type Filters = Record<'q' | 'platform' | 'status' | 'module', string>;

export default function RunIndex({
    project,
    can,
    runs,
    filters,
    modules,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    runs: Paginated<Run & { stats: RunStats }>;
    filters: Filters;
    modules: ModuleRef[];
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/runs`;
    const [q, setQ] = useState(filters.q);
    const filtered = Object.values(filters).some((v) => v !== '');
    const apply = (next: Partial<Filters>) =>
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ ...filters, q, ...next }).filter(
                    ([, v]) => v !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const latest = useRef(apply);
    useEffect(() => {
        latest.current = apply;
    });
    useEffect(() => {
        if (q === filters.q) {
            return;
        }

        const timer = setTimeout(() => latest.current({ q }), 350);

        return () => clearTimeout(timer);
    }, [q, filters.q]);

    const create = can.manageRuns && (
        <Button asChild>
            <Link href={`${base}/new`} data-test="new-run">
                <Plus />
                {t('runs.create')}
            </Link>
        </Button>
    );

    return (
        <>
            <Head title={`${t('projects.tab.runs')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                {runs.total === 0 && !filtered ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-green"
                                aria-hidden="true"
                            >
                                <CirclePlay />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('runs.empty')}
                            </strong>
                            <span>
                                <CodeText text={t('runs.empty_help')} />
                            </span>
                            <span className="flex flex-wrap justify-center gap-3">
                                {can.import && (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={`/projects/${project.code}/imports/new`}
                                        >
                                            <FileInput />
                                            {t('imports.new')}
                                        </Link>
                                    </Button>
                                )}
                                {create}
                            </span>
                        </div>
                    </section>
                ) : (
                    <section className="card grid gap-4">
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="field flex-1 basis-[240px]">
                                <Label htmlFor="run-q">
                                    {t('common.search')}
                                </Label>
                                <Input
                                    id="run-q"
                                    type="search"
                                    value={q}
                                    maxLength={100}
                                    placeholder={t('runs.search')}
                                    onChange={(e) => setQ(e.target.value)}
                                />
                            </div>
                            {filtered && (
                                <Button
                                    variant="ghost"
                                    onClick={() => {
                                        setQ('');
                                        apply({
                                            q: '',
                                            platform: '',
                                            status: '',
                                            module: '',
                                        });
                                    }}
                                >
                                    <FilterX />
                                    {t('audit.clear')}
                                </Button>
                            )}
                            {create}
                        </div>
                        <div className="filters__grid items-start">
                            <FilterSelect
                                id="run-status"
                                label={t('audit.field.status')}
                                value={filters.status}
                                options={['open', 'done'].map((value) => ({
                                    value,
                                    label: t(`runs.status.${value}`),
                                }))}
                                onChange={(status) => apply({ status })}
                            />
                            <FilterSelect
                                id="run-platform"
                                label={t('audit.field.platform')}
                                value={filters.platform}
                                options={['web', 'mobile', 'api'].map(
                                    (value) => ({
                                        value,
                                        label: t(`assets.platform.${value}`),
                                    }),
                                )}
                                onChange={(platform) => apply({ platform })}
                            />
                            <FilterSelect
                                id="run-module"
                                searchable
                                label={t('assets.module')}
                                value={filters.module}
                                options={modules.map((m) => ({
                                    value: m.prefix,
                                    label: `${m.prefix} · ${m.name}`,
                                }))}
                                onChange={(module) => apply({ module })}
                            />
                        </div>
                        <p className="muted" aria-live="polite">
                            {t('runs.total', {
                                count: formatNumber(runs.total, locale),
                            })}
                        </p>
                        {runs.data.length === 0 ? (
                            <div className="empty">{t('assets.no_match')}</div>
                        ) : (
                            <div className="table-wrap">
                                <table
                                    className="table"
                                    style={{ minWidth: 980 }}
                                >
                                    <thead>
                                        <tr>
                                            <th scope="col">
                                                {t('audit.type.test_run')}
                                            </th>
                                            <th scope="col" className="w-[36%]">
                                                {t('runs.result')}
                                            </th>
                                            <th scope="col">
                                                {t('audit.field.status')}
                                            </th>
                                            <th scope="col">
                                                {t('audit.field.platform')}
                                            </th>
                                            <th scope="col">
                                                {t('runs.date')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {runs.data.map((run) => (
                                            <tr key={run.id}>
                                                <td>
                                                    <span className="flex flex-wrap items-center gap-2">
                                                        <span className="code-chip">
                                                            {run.key}
                                                        </span>
                                                        {run.source ===
                                                            'ai' && (
                                                            <AgentPill
                                                                agent={
                                                                    run.agent
                                                                }
                                                            />
                                                        )}
                                                    </span>
                                                    <Link
                                                        className="text-link mt-1 block"
                                                        href={`${base}/${run.number}`}
                                                    >
                                                        {run.name}
                                                    </Link>
                                                    {run.module && (
                                                        <span className="block text-[var(--muted)]">
                                                            {run.module.name}
                                                        </span>
                                                    )}
                                                </td>
                                                <td>
                                                    <span className="grid gap-2">
                                                        <ResultBar
                                                            stats={run.stats}
                                                        />
                                                        <OutcomeLegend
                                                            stats={run.stats}
                                                        />
                                                    </span>
                                                </td>
                                                <td>
                                                    <RunStatusPill
                                                        status={run.status}
                                                    />
                                                </td>
                                                <td>
                                                    <PlatformLabel
                                                        platform={run.platform}
                                                    />
                                                </td>
                                                <td className="whitespace-nowrap">
                                                    {formatDate(
                                                        run.started_at ??
                                                            run.created_at ??
                                                            '',
                                                        locale,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <Pager page={runs} />
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

RunIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
