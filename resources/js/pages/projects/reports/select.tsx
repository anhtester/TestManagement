import { Head, Link, router } from '@inertiajs/react';
import { ListChecks, Play, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { PlatformLabel, platformIcon } from '@/components/asset-pills';
import RequirementField from '@/components/assets/requirement-field';
import { useGrowing } from '@/hooks/use-growing';
import TokenField from '@/components/assets/token-field';
import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import Markdown from '@/components/markdown';
import SubTabs from '@/components/sub-tabs';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { reportPages } from '@/lib/project-tabs';
import type { Platform } from '@/types/asset';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Reason = [string, (string | number)?, (string | number)?];
type Pick = {
    id: number;
    tc: string;
    scenario: string | null;
    module: string;
    platform: Platform;
    score: number;
    tier: 0 | 1 | 2;
    why: Reason[];
    minutes: number;
    estimated: boolean;
    reqs: string[];
    last: string | null;
};
type Result = {
    changed: string[];
    budget: number | null;
    minutes: number;
    must_minutes: number;
    picked: Pick[];
    skipped: Pick[];
    personal: Pick[];
    excluded: { tc: string; why: string }[];
    uncovered: string[];
    no_case: string[];
    /** Chỉ có test case ở nền tảng khác nền tảng đang chọn */
    other_platform: string[];
    dependent: string[];
};
type Input = {
    change: number[];
    req: string[];
    module: string[];
    platform: string;
    budget: number | null;
};

const TIERS = ['tier_must', 'tier_smoke', 'tier_score'];

function Row({ item, project }: { item: Pick; project: string }) {
    const t = useT();
    const locale = useLocale();

    return (
        <li className="grid gap-2 border-t border-[var(--border)] py-3 first:border-t-0">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span
                    className={`pill pill-no-dot ${['pill-red', 'pill-blue', ''][item.tier]}`}
                >
                    {t(`reports.select_${TIERS[item.tier]}`)}
                </span>
                <Link
                    className="text-link font-mono"
                    href={`/projects/${project}/test-cases?open=${item.tc}`}
                >
                    {item.tc}
                </Link>
                <PlatformLabel platform={item.platform} />
                <span className="ml-auto flex flex-wrap gap-x-4 text-[var(--muted)]">
                    <span>
                        {t('reports.select_score', {
                            score: formatNumber(item.score, locale),
                        })}
                    </span>
                    <span>
                        {t(
                            item.estimated
                                ? 'reports.select_minutes'
                                : 'reports.select_minutes_default',
                            { minutes: formatNumber(item.minutes, locale) },
                        )}
                    </span>
                </span>
            </div>
            {item.scenario && <Markdown inline text={item.scenario} />}
            <ul
                className="flex flex-wrap gap-2"
                aria-label={t('reports.select_why')}
            >
                {item.why.map(([code, a, b], i) => (
                    <li key={i} className="pill pill-no-dot">
                        {t(`reports.why.${code}`, {
                            value:
                                (code === 'risk' || code === 'priority') &&
                                a !== '-'
                                    ? t(`assets.level.${a}`)
                                    : String(a ?? ''),
                            points: String(b ?? ''),
                        })}
                    </li>
                ))}
            </ul>
        </li>
    );
}

/** Chọn test theo thay đổi và quỹ thời gian, thang điểm của skills-quality-insights; tạo luôn lần chạy từ danh sách */
export default function SelectPage({
    project,
    can,
    input,
    result,
    changes,
    modules,
    defaultMinutes,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    input: Input;
    result: Result | null;
    changes: {
        id: number;
        code: string;
        title: string;
        module: string | null;
    }[];
    modules: { prefix: string; name: string }[];
    defaultMinutes: number;
}) {
    const t = useT();
    const locale = useLocale();
    const n = (v: number) => formatNumber(v, locale);
    const url = `/projects/${project.code}/reports/select`;
    // mã chỉ duy nhất trong một module: hai module trùng mã thì ghi kèm module để phân biệt
    const nameOf = (c: (typeof changes)[number]) =>
        changes.some((x) => x.id !== c.id && x.code === c.code)
            ? `${c.code} · ${c.module ?? '-'}`
            : c.code;
    const [form, setForm] = useState({
        change: changes.filter((c) => input.change.includes(c.id)).map(nameOf),
        req: input.req,
        module: input.module,
        platform: input.platform,
        budget: input.budget === null ? '' : String(input.budget),
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const submit = () =>
        router.get(
            url,
            {
                change: changes
                    .filter((c) => form.change.includes(nameOf(c)))
                    .map((c) => c.id),
                req: form.req,
                module: form.module,
                platform: form.platform || undefined,
                budget: form.budget.trim() || undefined,
            },
            {
                preserveScroll: true,
                // không giữ thì trang dựng lại: lỗi không hiện, giá trị vừa nhập mất
                preserveState: true,
                onStart: () => setErrors({}),
                onError: setErrors,
            },
        );

    const picked = useGrowing(
        result?.picked.length ?? 0,
        JSON.stringify(input),
    );
    const skipped = useGrowing(
        result?.skipped.length ?? 0,
        JSON.stringify(input),
    );

    const createRun = () =>
        result &&
        router.post(
            `/projects/${project.code}/runs`,
            {
                name: t('reports.select_run_name', {
                    changes:
                        [...form.change, ...form.req].join(', ') ||
                        form.module.join(', '),
                }).slice(0, 255),
                platform: input.platform,
                test_cases: result.picked.map((p) => p.id),
            },
            {
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: (e) => setErrors(e),
            },
        );

    return (
        <>
            <Head title={`${t('reports.select')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={reportPages(project.code)}
                    label={t('reports.nav')}
                />
                <section className="card grid gap-5">
                    <header className="grid gap-1">
                        <h3>{t('reports.select')}</h3>
                        <p className="muted">
                            <CodeText text={t('reports.select_help')} />
                        </p>
                    </header>
                    <form
                        noValidate
                        className="grid gap-5 md:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            submit();
                        }}
                    >
                        <div className="field">
                            <Label htmlFor="s-change">
                                {t('reports.select_changes')}
                            </Label>
                            <TokenField
                                id="s-change"
                                value={form.change}
                                complete={/\S/}
                                suggestions={changes.map((c) => ({
                                    value: nameOf(c),
                                    label: c.title,
                                }))}
                                normalize={(v) => {
                                    const typed = v.trim().toLowerCase();
                                    const found =
                                        changes.find(
                                            (c) =>
                                                nameOf(c).toLowerCase() ===
                                                typed,
                                        ) ??
                                        changes.find(
                                            (c) =>
                                                c.code.toLowerCase() === typed,
                                        );

                                    return found ? nameOf(found) : '';
                                }}
                                onChange={(change) =>
                                    setForm({ ...form, change })
                                }
                            />
                        </div>
                        <div className="field">
                            <Label htmlFor="s-req">
                                {t('reports.select_reqs')}
                            </Label>
                            <RequirementField
                                id="s-req"
                                project={project.code}
                                value={form.req}
                                onChange={(req) => setForm({ ...form, req })}
                            />
                        </div>
                        <div className="field md:col-span-2">
                            <span className="label" id="s-modules">
                                {t('reports.select_modules')}
                            </span>
                            <div
                                className="flex flex-wrap gap-x-5 gap-y-2"
                                role="group"
                                aria-labelledby="s-modules"
                            >
                                {modules.map((m) => (
                                    <label key={m.prefix} className="check">
                                        <Checkbox
                                            checked={form.module.includes(
                                                m.prefix,
                                            )}
                                            onCheckedChange={(on) =>
                                                setForm({
                                                    ...form,
                                                    module:
                                                        on === true
                                                            ? [
                                                                  ...form.module,
                                                                  m.prefix,
                                                              ]
                                                            : form.module.filter(
                                                                  (x) =>
                                                                      x !==
                                                                      m.prefix,
                                                              ),
                                                })
                                            }
                                        />
                                        <span>{m.name}</span>
                                    </label>
                                ))}
                            </div>
                            <p className="help">
                                {t('reports.select_modules_help')}
                            </p>
                        </div>
                        <div className="field">
                            <Label htmlFor="s-platform">
                                {t('audit.field.platform')}
                            </Label>
                            <Combobox
                                id="s-platform"
                                value={form.platform}
                                options={[
                                    {
                                        value: '',
                                        label: t(
                                            'reports.select_all_platforms',
                                        ),
                                    },
                                    ...['web', 'mobile', 'api'].map((p) => ({
                                        value: p,
                                        label: t(`assets.platform.${p}`),
                                        icon: platformIcon(p),
                                    })),
                                ]}
                                onChange={(platform) =>
                                    setForm({ ...form, platform })
                                }
                            />
                        </div>
                        <div className="field">
                            <Label htmlFor="s-budget">
                                {t('reports.select_budget')}
                            </Label>
                            <Input
                                id="s-budget"
                                inputMode="numeric"
                                placeholder="60"
                                value={form.budget}
                                aria-invalid={errors.budget ? true : undefined}
                                aria-describedby="s-budget-help"
                                onChange={(e) =>
                                    setForm({ ...form, budget: e.target.value })
                                }
                            />
                            <p className="help" id="s-budget-help">
                                {t('reports.select_budget_help', {
                                    minutes: n(defaultMinutes),
                                })}
                            </p>
                            <InputError message={errors.budget} />
                        </div>
                        <div className="form-actions md:col-span-2">
                            <Button
                                data-test="select-tests"
                                // có kết quả thì nút chính là Tạo lần chạy
                                variant={result ? 'outline' : 'default'}
                            >
                                <ListChecks />
                                {t('reports.select_go')}
                            </Button>
                        </div>
                    </form>
                </section>

                {result && (
                    <section className="card grid gap-4" data-test="selection">
                        <header className="flex flex-wrap items-start justify-between gap-3">
                            <div className="grid gap-1">
                                <h3>
                                    {t('reports.select_result', {
                                        count: n(result.picked.length),
                                        minutes: n(result.minutes),
                                    })}
                                </h3>
                                <p className="muted">
                                    {t('reports.select_summary', {
                                        budget:
                                            result.budget === null
                                                ? t('reports.select_no_budget')
                                                : t('reports.select_minutes', {
                                                      minutes: n(result.budget),
                                                  }),
                                        skipped: n(result.skipped.length),
                                        personal: n(result.personal.length),
                                        excluded: n(result.excluded.length),
                                    })}
                                </p>
                            </div>
                            {can.manageRuns && result.picked.length > 0 && (
                                <div className="grid justify-items-end gap-1">
                                    <Button
                                        disabled={busy || input.platform === ''}
                                        onClick={createRun}
                                        data-test="create-run"
                                    >
                                        <Play />
                                        {t('reports.select_create_run')}
                                    </Button>
                                    {input.platform === '' && (
                                        <span className="help">
                                            {t('reports.select_need_platform')}
                                        </span>
                                    )}
                                    <InputError
                                        message={
                                            errors.name ??
                                            errors.platform ??
                                            errors.test_cases
                                        }
                                    />
                                </div>
                            )}
                        </header>
                        {result.budget !== null &&
                            result.must_minutes > result.budget && (
                                <div className="callout callout-amber">
                                    <TriangleAlert className="i" aria-hidden />
                                    <span>
                                        {t('reports.select_over_budget', {
                                            minutes: n(result.must_minutes),
                                            budget: n(result.budget),
                                        })}
                                    </span>
                                </div>
                            )}
                        {result.no_case.length > 0 && (
                            <div className="callout callout-red">
                                <TriangleAlert className="i" aria-hidden />
                                <CodeText
                                    text={t('reports.select_no_case', {
                                        reqs: result.no_case
                                            .map((r) => `\`${r}\``)
                                            .join(', '),
                                    })}
                                />
                            </div>
                        )}
                        {result.other_platform.length > 0 && (
                            <div className="callout callout-amber">
                                <TriangleAlert className="i" aria-hidden />
                                <CodeText
                                    text={t('reports.select_other_platform', {
                                        reqs: result.other_platform
                                            .map((r) => `\`${r}\``)
                                            .join(', '),
                                    })}
                                />
                            </div>
                        )}
                        {result.picked.length === 0 ? (
                            <p className="muted">{t('reports.select_none')}</p>
                        ) : (
                            <ol className="grid" data-test="picked">
                                {result.picked
                                    .slice(0, picked.limit)
                                    .map((p) => (
                                        <Row
                                            key={p.id}
                                            item={p}
                                            project={project.code}
                                        />
                                    ))}
                            </ol>
                        )}
                        {picked.more}
                        {result.skipped.length > 0 && (
                            <details className="more">
                                <summary>
                                    {t('reports.select_skipped', {
                                        count: n(result.skipped.length),
                                    })}
                                </summary>
                                <ol className="grid">
                                    {result.skipped
                                        .slice(0, skipped.limit)
                                        .map((p) => (
                                            <Row
                                                key={p.id}
                                                item={p}
                                                project={project.code}
                                            />
                                        ))}
                                </ol>
                                {skipped.more}
                            </details>
                        )}
                        {result.personal.length > 0 && (
                            <p className="muted">
                                <CodeText
                                    text={t('reports.select_personal', {
                                        cases: result.personal
                                            .map((p) => `\`${p.tc}\``)
                                            .join(', '),
                                    })}
                                />
                            </p>
                        )}
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

SelectPage.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
