import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, Flame, ShieldCheck, TriangleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { PlatformLabel } from '@/components/asset-pills';
import FilterSelect from '@/components/filter-select';
import SubTabs from '@/components/sub-tabs';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { reportPages } from '@/lib/project-tabs';
import type { MilestoneRef } from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { RiskFactor, RiskUnit } from '@/types/report';

const LEVEL: Record<RiskUnit['level'], [string, LucideIcon]> = {
    high: ['pill-red', Flame],
    medium: ['pill-amber', TriangleAlert],
    low: ['pill-green', ShieldCheck],
};

const FACTORS: RiskFactor[] = ['C', 'D', 'I', 'G', 'B'];

/** Điểm một yếu tố: ba ô, tô đủ số điểm */
function Factor({ code, points }: { code: RiskFactor; points: number }) {
    const t = useT();

    return (
        <span className="grid content-start gap-2">
            <span className="text-[var(--muted)]">
                {t(`reports.factor.${code}`)}
            </span>
            <span className="flex items-center gap-2">
                <span className="risk-dots" aria-hidden="true">
                    {[1, 2, 3].map((step) => (
                        <span
                            key={step}
                            className={step <= points ? `is-${points}` : ''}
                        />
                    ))}
                </span>
                {points}/3
            </span>
        </span>
    );
}

/** Rủi ro release theo module × nền tảng; điểm hiện đủ thành phần để người đọc cãi được với con số */
export default function RiskPage({
    project,
    can,
    units,
    days,
    milestone,
    milestones,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    units: RiskUnit[];
    days: number;
    milestone: string | null;
    milestones: MilestoneRef[];
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const n = (value: number) => formatNumber(value, locale);
    const reasons = ({ facts: f, no_data }: RiskUnit) =>
        [
            f.changes > 0 && t('reports.fact.changes', { count: n(f.changes) }),
            f.removed > 0 && t('reports.fact.removed', { count: n(f.removed) }),
            f.uncovered > 0 &&
                t('reports.fact.uncovered', { count: n(f.uncovered) }),
            f.bugs > 0 &&
                t('reports.fact.bugs', {
                    count: n(f.bugs),
                    points: n(f.points),
                }),
            f.critical > 0 &&
                t('reports.fact.critical', { count: n(f.critical) }),
            no_data
                ? t('reports.fact.never_run')
                : t('reports.fact.fail_rate', { rate: n(f.fail_rate) }),
            f.shaky > 0 && t('reports.fact.shaky', { count: n(f.shaky) }),
            f.cases === 0
                ? t('reports.fact.no_cases')
                : t('reports.fact.ran', { rate: n(f.ran), total: n(f.cases) }),
            f.cases > 0 && t('reports.fact.serious', { rate: n(f.serious) }),
        ].filter(Boolean);

    return (
        <>
            <Head title={`${t('reports.risk')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={reportPages(project.code)}
                    label={t('reports.nav')}
                />
                <section className="card grid gap-5">
                    <header className="grid gap-1">
                        <h3>{t('reports.risk')}</h3>
                        <p className="muted">
                            {t(
                                milestone
                                    ? 'reports.risk_help_milestone'
                                    : 'reports.risk_help',
                                { days },
                            )}
                        </p>
                    </header>
                    {milestones.length > 0 && (
                        <div className="max-w-sm">
                            <FilterSelect
                                id="risk-milestone"
                                label={t('plans.milestone')}
                                value={milestone ?? ''}
                                options={milestones.map((m) => ({
                                    value: m.slug,
                                    label: m.name,
                                }))}
                                onChange={(slug) =>
                                    router.get(
                                        `${root}/reports/risk`,
                                        { milestone: slug || 'all' },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                        </div>
                    )}
                </section>
                {units.length === 0 ? (
                    <section className="card">
                        <div className="empty">{t('plans.no_units')}</div>
                    </section>
                ) : (
                    <ul className="grid gap-4" data-test="risk-units">
                        {units.map((u) => {
                            const [tone, Icon] = LEVEL[u.level];

                            return (
                                <li
                                    key={`${u.module.prefix}-${u.platform}`}
                                    className="card grid gap-4"
                                >
                                    <header className="flex flex-wrap items-center justify-between gap-3">
                                        <span className="flex flex-wrap items-center gap-3">
                                            <h3>
                                                <Link
                                                    className="text-link"
                                                    href={`${root}/reports?module=${u.module.prefix}`}
                                                >
                                                    {u.module.name}
                                                </Link>
                                            </h3>
                                            <PlatformLabel
                                                platform={u.platform}
                                            />
                                            {u.no_data && (
                                                <span className="pill pill-no-dot">
                                                    {t('reports.no_data')}
                                                </span>
                                            )}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-3">
                                            <strong className="text-[length:var(--fs-lead)]">
                                                {t('reports.score', {
                                                    score: n(u.score),
                                                })}
                                            </strong>
                                            <span
                                                className={`pill pill-no-dot ${tone}`}
                                            >
                                                <Icon
                                                    className="size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                {t(
                                                    `reports.risk_level.${u.level}`,
                                                )}
                                            </span>
                                        </span>
                                    </header>
                                    <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
                                        {FACTORS.map((code) => (
                                            <Factor
                                                key={code}
                                                code={code}
                                                points={u.factors[code]}
                                            />
                                        ))}
                                    </div>
                                    <ul className="flex flex-wrap gap-x-5 gap-y-1">
                                        {reasons(u).map((text) => (
                                            <li key={String(text)}>{text}</li>
                                        ))}
                                    </ul>
                                    {u.forced && (
                                        <p className="muted">
                                            {t('reports.forced')}
                                        </p>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
                <details className="accordion">
                    <summary>
                        {t('reports.method')}
                        <ChevronDown
                            className="i dropdown__chev"
                            aria-hidden="true"
                        />
                    </summary>
                    <div className="accordion__body grid gap-2">
                        <span>{t('reports.method_formula')}</span>
                        <span>{t('reports.method_levels')}</span>
                        <span>{t('reports.method_missing')}</span>
                    </div>
                </details>
            </ProjectLayout>
        </>
    );
}

RiskPage.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
