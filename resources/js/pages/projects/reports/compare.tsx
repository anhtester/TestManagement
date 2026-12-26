import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeftRight, ArrowRight } from 'lucide-react';
import { useState } from 'react';
import HScroll from '@/components/h-scroll';
import Markdown from '@/components/markdown';
import { OutcomeBadge } from '@/components/runs/pills';
import SubTabs from '@/components/sub-tabs';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { reportPages } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Outcome } from '@/types/run';

const CHANGES = [
    'regressed',
    'fixed',
    'changed',
    'same',
    'only_a',
    'only_b',
] as const;
type Change = (typeof CHANGES)[number];

/** Màu theo ý nghĩa: hỏng đi đỏ, sửa được xanh lá, đổi khác vàng, còn lại xám */
const TONE: Record<Change, string> = {
    regressed: 'pill-red',
    fixed: 'pill-green',
    changed: 'pill-amber',
    same: '',
    only_a: '',
    only_b: 'pill-blue',
};

type RunRef = {
    key: string;
    name: string | null;
    platform: string;
    environment: string | null;
};

type Row = {
    key: string;
    title: string | null;
    module: string | null;
    /** false: test case không có trong lần chạy đó */
    a: Outcome | null | false;
    b: Outcome | null | false;
    change: Change;
};

function Result({ value }: { value: Outcome | null | false }) {
    const t = useT();

    return value === false ? (
        <span className="text-[var(--muted)]">
            {t('reports.compare_absent')}
        </span>
    ) : (
        <OutcomeBadge result={value} />
    );
}

/** So sánh hai lần chạy (đợt 5, tham khảo TestRail): test case nào đổi kết quả giữa lần A và lần B */
export default function ComparePage({
    project,
    can,
    a,
    b,
    show,
    counts,
    rows,
    runs,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    a: RunRef | null;
    b: RunRef | null;
    show: '' | 'all';
    counts: Record<Change, number> | null;
    rows: Row[];
    runs: { value: string; label: string }[];
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const url = `${root}/reports/compare`;
    const [picked, setOnly] = useState<Change | ''>('');
    // đổi cặp lần chạy mà loại đang chọn không còn mục nào (chip biến mất) thì về Tất cả
    const only =
        picked !== '' &&
        (counts?.[picked] ?? 0) > 0 &&
        (show === 'all' || picked !== 'same')
            ? picked
            : '';
    const go = (next: Record<string, string>) =>
        router.get(
            url,
            Object.fromEntries(
                Object.entries({
                    a: a?.key ?? '',
                    b: b?.key ?? '',
                    show,
                    ...next,
                }).filter(([, v]) => v !== ''),
            ),
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const shown = only === '' ? rows : rows.filter((r) => r.change === only);

    return (
        <>
            <Head title={`${t('reports.compare')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={reportPages(project.code)}
                    label={t('reports.nav')}
                />
                <section className="card grid gap-4">
                    <header className="grid gap-1">
                        <h3>{t('reports.compare')}</h3>
                        <p className="muted">{t('reports.compare_help')}</p>
                    </header>
                    <div className="grid items-end gap-3 md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
                        <div className="field">
                            <Label htmlFor="cmp-a">
                                {t('reports.compare_a')}
                            </Label>
                            <Combobox
                                id="cmp-a"
                                searchable
                                value={a?.key ?? ''}
                                placeholder={t('reports.compare_pick')}
                                options={runs}
                                onChange={(value) => go({ a: value })}
                            />
                        </div>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label={t('reports.compare_swap')}
                            data-tip={t('reports.compare_swap')}
                            disabled={!a || !b}
                            data-test="swap"
                            onClick={() =>
                                go({ a: b?.key ?? '', b: a?.key ?? '' })
                            }
                        >
                            <ArrowLeftRight />
                        </Button>
                        <div className="field">
                            <Label htmlFor="cmp-b">
                                {t('reports.compare_b')}
                            </Label>
                            <Combobox
                                id="cmp-b"
                                searchable
                                value={b?.key ?? ''}
                                placeholder={t('reports.compare_pick')}
                                options={runs}
                                onChange={(value) => go({ b: value })}
                            />
                        </div>
                    </div>
                    {a && b && a.platform !== b.platform && (
                        <div className="callout callout-amber">
                            <span>{t('reports.compare_platforms')}</span>
                        </div>
                    )}
                </section>

                {counts && (
                    <section
                        className="card grid gap-4"
                        data-test="compare-result"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                className="chip"
                                aria-pressed={only === ''}
                                onClick={() => setOnly('')}
                            >
                                {t('audit.all')}{' '}
                                {formatNumber(rows.length, locale)}
                            </button>
                            {CHANGES.filter(
                                (c) =>
                                    counts[c] > 0 &&
                                    (show === 'all' || c !== 'same'),
                            ).map((c) => (
                                <button
                                    key={c}
                                    type="button"
                                    className="chip"
                                    aria-pressed={only === c}
                                    data-test={`change-${c}`}
                                    onClick={() => setOnly(only === c ? '' : c)}
                                >
                                    {t(`reports.change.${c}`)}{' '}
                                    {formatNumber(counts[c], locale)}
                                </button>
                            ))}
                            <label className="check ml-auto">
                                <Checkbox
                                    checked={show === 'all'}
                                    data-test="show-same"
                                    onCheckedChange={(on) =>
                                        go({ show: on === true ? 'all' : '' })
                                    }
                                />
                                {t('reports.compare_show_same', {
                                    count: formatNumber(counts.same, locale),
                                })}
                            </label>
                        </div>
                        {shown.length === 0 ? (
                            <div className="empty">
                                {t('reports.compare_nothing')}
                            </div>
                        ) : (
                            <HScroll className="table-wrap">
                                <table className="table">
                                    <thead>
                                        <tr>
                                            <th scope="col" className="w-full">
                                                Test case
                                            </th>
                                            <th scope="col">
                                                {a && (
                                                    <Link
                                                        className="text-link"
                                                        href={`${root}/run/${a.key}`}
                                                    >
                                                        {a.key}
                                                    </Link>
                                                )}
                                            </th>
                                            <th
                                                scope="col"
                                                aria-hidden="true"
                                            />
                                            <th scope="col">
                                                {b && (
                                                    <Link
                                                        className="text-link"
                                                        href={`${root}/run/${b.key}`}
                                                    >
                                                        {b.key}
                                                    </Link>
                                                )}
                                            </th>
                                            <th scope="col">
                                                {t('reports.compare_change')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {shown.map((r) => (
                                            <tr
                                                key={r.key}
                                                data-test={`cmp-${r.key}`}
                                            >
                                                <td>
                                                    <span className="grid gap-1">
                                                        <Link
                                                            className="code-chip justify-self-start"
                                                            href={`${root}/test-cases?open=${r.key}`}
                                                        >
                                                            {r.key}
                                                        </Link>
                                                        <Markdown
                                                            inline
                                                            text={r.title}
                                                        />
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap">
                                                    {a && r.a ? (
                                                        <Link
                                                            className="text-link"
                                                            href={`${root}/run/${a.key}?open=${r.key}`}
                                                        >
                                                            <Result
                                                                value={r.a}
                                                            />
                                                        </Link>
                                                    ) : (
                                                        <Result value={r.a} />
                                                    )}
                                                </td>
                                                <td aria-hidden="true">
                                                    {/* cao bằng một dòng chữ để mũi tên thẳng hàng với kết quả hai bên */}
                                                    <span className="flex h-[var(--lh-body)] items-center">
                                                        <ArrowRight className="size-4 text-[var(--muted)]" />
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap">
                                                    {b && r.b ? (
                                                        <Link
                                                            className="text-link"
                                                            href={`${root}/run/${b.key}?open=${r.key}`}
                                                        >
                                                            <Result
                                                                value={r.b}
                                                            />
                                                        </Link>
                                                    ) : (
                                                        <Result value={r.b} />
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap">
                                                    <span
                                                        className={`pill pill-no-dot ${TONE[r.change]}`}
                                                    >
                                                        {t(
                                                            `reports.change.${r.change}`,
                                                        )}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </HScroll>
                        )}
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

ComparePage.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
