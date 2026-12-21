import { Head, Link } from '@inertiajs/react';
import { Flag, Plus } from 'lucide-react';
import CodeText from '@/components/code-text';
import {
    MilestoneStatusPill,
    RecommendationPill,
} from '@/components/plans/pills';
import { OutcomeLegend, ResultBar } from '@/components/runs/pills';
import SubTabs from '@/components/sub-tabs';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { planPages } from '@/lib/project-tabs';
import type { Milestone, MilestoneSummary } from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

export default function MilestoneIndex({
    project,
    can,
    milestones,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    milestones: (Milestone & { report: MilestoneSummary })[];
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/plans`;
    const n = (value: number) => formatNumber(value, locale);
    const create = can.managePlans && (
        <Button asChild>
            <Link href={`${base}/new`} data-test="new-milestone">
                <Plus />
                {t('plans.create')}
            </Link>
        </Button>
    );

    return (
        <>
            <Head title={`${t('projects.tab.plans')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <SubTabs
                        pages={planPages(project.code)}
                        label={t('plans.nav')}
                    />
                    {milestones.length > 0 && create}
                </div>
                {milestones.length === 0 ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-blue"
                                aria-hidden="true"
                            >
                                <Flag />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('plans.empty')}
                            </strong>
                            <span>
                                <CodeText text={t('plans.empty_help')} />
                            </span>
                            {create}
                        </div>
                    </section>
                ) : (
                    <ul className="grid items-stretch gap-4 lg:grid-cols-2">
                        {milestones.map((m) => (
                            <li
                                key={m.id}
                                className="card flex flex-col gap-4"
                                data-test={`milestone-${m.slug}`}
                            >
                                <header className="grid gap-2">
                                    <span className="flex flex-wrap items-center gap-2">
                                        <span className="code-chip">
                                            {m.slug}
                                        </span>
                                        <MilestoneStatusPill
                                            status={m.status}
                                        />
                                        <RecommendationPill
                                            value={
                                                m.decision ??
                                                m.report.recommendation
                                            }
                                        />
                                    </span>
                                    <h3 className="[overflow-wrap:anywhere]">
                                        <Link
                                            className="text-link"
                                            href={`${base}/${m.slug}`}
                                        >
                                            {m.name}
                                        </Link>
                                    </h3>
                                    <span className="text-[var(--muted)]">
                                        {[
                                            m.version,
                                            m.starts_on &&
                                                t('plans.from', {
                                                    date: formatDate(
                                                        m.starts_on,
                                                        locale,
                                                    ),
                                                }),
                                            m.due_on &&
                                                t('plans.due', {
                                                    date: formatDate(
                                                        m.due_on,
                                                        locale,
                                                    ),
                                                }),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ') || t('plans.no_dates')}
                                    </span>
                                </header>
                                <div className="mt-auto grid gap-3">
                                    <ResultBar stats={m.report.total} />
                                    <OutcomeLegend stats={m.report.total} />
                                    <span className="flex flex-wrap gap-x-5 gap-y-1 text-[var(--muted)]">
                                        <span>
                                            {t('plans.criteria_met', {
                                                met: n(m.report.met),
                                                total: n(m.report.criteria),
                                            })}
                                        </span>
                                        <span>
                                            {t('plans.units_run', {
                                                run: n(m.report.units_run),
                                                total: n(m.report.units),
                                            })}
                                        </span>
                                        <span>
                                            {t('plans.open_bugs', {
                                                count: n(m.report.bugs),
                                            })}
                                        </span>
                                    </span>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </ProjectLayout>
        </>
    );
}

MilestoneIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
