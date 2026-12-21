import { Head, Link, router } from '@inertiajs/react';
import { FileClock, FileInput, SearchX } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Fact } from '@/components/asset-browser';
import FilterSelect from '@/components/filter-select';
import Markdown from '@/components/markdown';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import RequirementTabs from '@/components/requirement-tabs';
import TemplateLinks from '@/components/template-links';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Change = {
    id: number;
    module: string;
    date: string;
    type: string | null;
    source: string | null;
    summary: string;
    affected_requirements: string | null;
    affected_test_cases: string | null;
};

/** Các cột đi kèm mỗi thay đổi; ô trống thì không hiện */
const FACTS = [
    'affected_requirements',
    'affected_test_cases',
    'source',
] as const;

/** Chờ người dùng ngừng gõ rồi mới tìm */
const TYPING_MS = 350;

function ChangeEntry({ change }: { change: Change }) {
    const t = useT();
    const locale = useLocale();

    return (
        <li className="grid gap-3 border-l-2 border-[var(--border-strong)] pl-4">
            <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <time dateTime={change.date} className="font-semibold">
                    {formatDate(change.date, locale)}
                </time>
                <span className="code-chip">{change.module}</span>
                {change.type && <span>{change.type}</span>}
            </span>
            <Markdown text={change.summary} />
            <dl className="facts">
                {FACTS.filter((field) => change[field]).map((field) => (
                    <Fact key={field} label={t(`audit.field.${field}`)}>
                        <Markdown inline text={change[field]} />
                    </Fact>
                ))}
            </dl>
        </li>
    );
}

/** Nhật ký thay đổi trong tài liệu requirement của các module, mới nhất trước */
export default function Changes({
    project,
    can,
    filters,
    modules,
    items,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    filters: { module: string; q: string };
    modules: { prefix: string; name: string }[];
    items: Paginated<Change>;
}) {
    const t = useT();
    const locale = useLocale();
    const [q, setQ] = useState(filters.q);

    const apply = (next: { module?: string; q?: string }) => {
        const wanted = { module: filters.module, q, ...next };

        router.get(
            `/projects/${project.code}/requirements/changes`,
            Object.fromEntries(
                Object.entries(wanted).filter(([, v]) => v !== ''),
            ),
            {
                only: ['filters', 'items'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    // tìm sau khi ngừng gõ; bản mới nhất của apply luôn mang đủ bộ lọc hiện tại
    const latest = useRef(apply);
    useEffect(() => {
        latest.current = apply;
    });
    useEffect(() => {
        if (q === filters.q) {
            return;
        }

        const timer = setTimeout(() => latest.current({ q }), TYPING_MS);

        return () => clearTimeout(timer);
    }, [q, filters.q]);

    return (
        <>
            <Head title={`${t('notes.changes')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <div className="grid gap-3">
                    <RequirementTabs project={project.code} />
                    <p className="muted">{t('notes.help_changes')}</p>
                </div>
                {modules.length === 0 ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-blue"
                                aria-hidden="true"
                            >
                                <FileClock />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('notes.empty_changes')}
                            </strong>
                            {can.import && (
                                <>
                                    <Button asChild>
                                        <Link
                                            href={`/projects/${project.code}/imports/new`}
                                        >
                                            <FileInput />
                                            {t('imports.new')}
                                        </Link>
                                    </Button>
                                    <span>{t('imports.template_help')}</span>
                                    <TemplateLinks
                                        projectCode={project.code}
                                        kinds={['requirements']}
                                    />
                                </>
                            )}
                        </div>
                    </section>
                ) : (
                    <section className="card grid gap-4">
                        <div className="grid items-start gap-3 sm:grid-cols-2">
                            <div className="field">
                                <Label htmlFor="change-q">
                                    {t('common.search')}
                                </Label>
                                <Input
                                    id="change-q"
                                    type="search"
                                    value={q}
                                    maxLength={100}
                                    placeholder={t('notes.search_changes')}
                                    onChange={(e) => setQ(e.target.value)}
                                    onKeyDown={(e) =>
                                        e.key === 'Enter' && apply({ q })
                                    }
                                />
                            </div>
                            <FilterSelect
                                id="change-module"
                                searchable
                                label={t('assets.module')}
                                value={filters.module}
                                options={modules.map((m) => ({
                                    value: m.prefix,
                                    label: m.name,
                                }))}
                                onChange={(module) => apply({ module })}
                            />
                        </div>
                        <p className="muted" aria-live="polite">
                            {t('assets.total', {
                                count: formatNumber(items.total, locale),
                            })}
                        </p>
                        {items.data.length === 0 ? (
                            <div className="empty">
                                <span
                                    className="stat__icon tone-slate"
                                    aria-hidden="true"
                                >
                                    <SearchX />
                                </span>
                                <strong className="text-[var(--text)]">
                                    {t('assets.no_match')}
                                </strong>
                            </div>
                        ) : (
                            <ol className="grid gap-6" data-test="changes">
                                {items.data.map((change) => (
                                    <ChangeEntry
                                        key={change.id}
                                        change={change}
                                    />
                                ))}
                            </ol>
                        )}
                        <Pager page={items} />
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

Changes.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
