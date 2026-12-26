import { formatDateTime } from '@/lib/audit';
import { Head, Link, router } from '@inertiajs/react';
import { FileClock, FileInput, SearchX } from 'lucide-react';
import { assetUrl, Fact } from '@/components/asset-browser';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Markdown from '@/components/markdown';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import RequirementTabs from '@/components/requirement-tabs';
import TemplateLinks from '@/components/template-links';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { useSearchBox } from '@/hooks/use-search-box';

type Change = {
    id: number;
    module: string;
    date: string;
    type: string | null;
    source: string | null;
    summary: string;
    affected_requirements: string | null;
    affected_test_cases: string | null;
    /** giờ ghi trong tài liệu, nếu có */
    time: string | null;
    /** lúc dòng này được nhập vào hệ thống */
    recorded_at: string | null;
    project: string;
};

/** Các cột đi kèm mỗi thay đổi; ô trống thì không hiện */
const FACTS = [
    'affected_requirements',
    'affected_test_cases',
    'source',
] as const;

/** Chờ người dùng ngừng gõ rồi mới tìm */
function ChangeEntry({ change }: { change: Change }) {
    const t = useT();
    const locale = useLocale();

    return (
        <li className="grid gap-3 border-l-2 border-[var(--border-strong)] pl-4">
            <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <time dateTime={change.date} className="font-semibold">
                    {[change.time, formatDate(change.date, locale)]
                        .filter(Boolean)
                        .join(' ')}
                </time>
                <Link
                    className="code-chip"
                    href={assetUrl(change.project, 'requirements', {
                        module: change.module,
                    })}
                >
                    {change.module}
                </Link>
                {change.type && <span>{change.type}</span>}
            </span>
            <Markdown text={change.summary} />
            <dl className="facts facts-roomy">
                {FACTS.filter((field) => change[field]).map((field) => (
                    <Fact key={field} label={t(`audit.field.${field}`)}>
                        <Markdown inline linked text={change[field]} />
                    </Fact>
                ))}
                {change.recorded_at && (
                    <Fact label={t('changes.recorded_at')}>
                        {formatDateTime(change.recorded_at, locale)}
                    </Fact>
                )}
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

    const visit = (next: { module?: string; q?: string }) => {
        const wanted = { ...filters, ...next };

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
    const search = useSearchBox(filters.q, (q) => visit({ q }));
    const q = search.q;
    const apply = (next: { module?: string; q?: string }) => {
        search.send(next.q ?? q);
        visit({ q, ...next });
    };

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
                        <FilterBar
                            id="changes"
                            search={{
                                id: 'change-q',
                                value: q,
                                placeholder: t('notes.search_changes'),
                                onChange: search.type,
                                onSubmit: () => apply({ q }),
                            }}
                            active={filters.module ? 1 : 0}
                            onClear={
                                filters.module !== '' || q !== ''
                                    ? () => {
                                          apply({ module: '', q: '' });
                                      }
                                    : undefined
                            }
                        >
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
                        </FilterBar>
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
