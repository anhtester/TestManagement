import { Link, router } from '@inertiajs/react';
import {
    Check,
    Copy,
    FileInput,
    FilterX,
    ListFilter,
    SearchX,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import ExportMenu from '@/components/export-menu';
import { HistoryList } from '@/components/history-list';
import type { HistoryType } from '@/components/history-list';
import Markdown from '@/components/markdown';
import { ModuleSelects, ModuleTree } from '@/components/module-tree';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import VersionCompare from '@/components/version-compare';
import TemplateLinks from '@/components/template-links';
import type { TemplateKind } from '@/components/template-links';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { AssetFilters, TreeModule } from '@/types/asset';

/** Dưới bề rộng này chi tiết thay chỗ danh sách (cùng ngưỡng với .split trong components.css) */
const NARROW = '(max-width: 1279px)';

/** Chờ người dùng ngừng gõ rồi mới tìm */
const TYPING_MS = 350;

type Wide = true | 'widest';

type Row = { id: number; key: string; title: string | null };

/** Chỉ đưa bộ lọc có giá trị lên địa chỉ */
function query(filters: Record<string, string>): Record<string, string> {
    return Object.fromEntries(
        Object.entries(filters).filter(([, v]) => v !== ''),
    );
}

/** Link mở một mục ở màn requirement hoặc test case từ màn khác */
export function assetUrl(
    project: string,
    page:
        | 'requirements'
        | 'test-cases'
        | 'requirements/ambiguities'
        | 'requirements/risks',
    filters: Record<string, string>,
): string {
    return `/projects/${project}/${page}?${new URLSearchParams(query(filters))}`;
}

/**
 * Khung chung của màn Requirement, Test case, AMB và RISK: cây module, ô tìm, bộ lọc, danh sách và chi tiết cạnh nhau.
 * Mọi trạng thái nằm trên địa chỉ trang nên gửi link là người khác thấy đúng như vậy.
 */
export default function AssetBrowser<T extends Row>({
    url,
    filters,
    tree,
    items,
    detail,
    columns,
    cells,
    badges,
    filterFields,
    filterKeys,
    summary,
    labels,
    project,
    template,
    canImport,
    exportable = false,
}: {
    url: string;
    filters: AssetFilters;
    tree: TreeModule[];
    items: Paginated<T>;
    detail: ReactNode;
    /** Tiêu đề các cột sau cột đầu; wide: chỉ hiện khi chưa mở chi tiết; widest: thêm điều kiện màn rất rộng */
    columns: { label: string; wide?: Wide }[];
    /** Nội dung từng cột, cùng thứ tự với columns */
    cells: (row: T) => ReactNode[];
    /** Nhãn đứng cạnh mã (Deprecated…) */
    badges?: (row: T) => ReactNode;
    filterFields: (apply: (next: Record<string, string>) => void) => ReactNode;
    /** Các bộ lọc nằm trong khung "Bộ lọc" */
    filterKeys: string[];
    summary?: ReactNode;
    labels: {
        item: string;
        tree: string;
        group: string;
        noGroup: string;
        search: string;
        empty: string;
    };
    /** Mã project, và loại file mẫu mời tải khi chưa có dữ liệu */
    project: string;
    template: TemplateKind;
    canImport: boolean;
    /** Có nút Xuất (requirement, test case) */
    exportable?: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const [q, setQ] = useState(filters.q);
    const active = filterKeys.filter((k) => filters[k] !== '').length;
    const [showFilters, setShowFilters] = useState(false);
    const list = useRef<HTMLDivElement>(null);
    const hasDetail = detail !== null;

    const apply = (next: Record<string, string>) =>
        router.get(url, query({ ...filters, q, ...next }), {
            only: ['filters', 'items', 'item', 'coverage', 'waiting'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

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

    // đóng chi tiết ở màn hẹp: danh sách hiện lại, đưa về đúng dòng vừa xem
    const lastOpen = useRef('');
    useEffect(() => {
        if (
            !hasDetail &&
            lastOpen.current &&
            window.matchMedia(NARROW).matches
        ) {
            list.current
                ?.querySelector(`[data-key="${CSS.escape(lastOpen.current)}"]`)
                ?.scrollIntoView({ block: 'center' });
        }

        lastOpen.current = filters.open;
    }, [hasDetail, filters.open]);

    const openUrl = (key: string) =>
        `${url}?${new URLSearchParams(query({ ...filters, open: key }))}`;
    const open = (key: string) =>
        router.get(
            openUrl(key),
            {},
            {
                only: ['filters', 'item'],
                preserveState: true,
                preserveScroll: true,
                replace: hasDetail,
            },
        );

    /** Mũi tên lên / xuống đi giữa các dòng, Enter mở */
    const onKeyDown = (e: KeyboardEvent<HTMLElement>) => {
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') {
            return;
        }

        const rows = [
            ...e.currentTarget.querySelectorAll<HTMLElement>('a[data-key]'),
        ];
        const next =
            rows[
                rows.indexOf(document.activeElement as HTMLElement) +
                    (e.key === 'ArrowDown' ? 1 : -1)
            ];

        if (next) {
            e.preventDefault();
            next.focus();
        }
    };

    const treeProps = {
        tree,
        module: filters.module,
        group: filters.group,
        noGroup: labels.noGroup,
        onSelect: (module: string, group: string) => apply({ module, group }),
    };
    const filtered =
        active > 0 || filters.q !== '' || filters.module !== '' || q !== '';
    const isEmpty = tree.every((m) => m.count === 0);
    const reset = () => {
        setQ('');
        router.get(url, query({ open: filters.open }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    if (isEmpty) {
        return (
            <section className="card">
                <div className="empty">
                    <span className="stat__icon tone-blue" aria-hidden="true">
                        <FileInput />
                    </span>
                    <strong className="text-[var(--text)]">
                        {labels.empty}
                    </strong>
                    {canImport && (
                        <>
                            <Button asChild>
                                <Link href={`/projects/${project}/imports/new`}>
                                    <FileInput />
                                    {t('imports.new')}
                                </Link>
                            </Button>
                            <span>{t('imports.template_help')}</span>
                            <TemplateLinks
                                projectCode={project}
                                kinds={[template]}
                            />
                        </>
                    )}
                </div>
            </section>
        );
    }

    return (
        <div className={cn('split', hasDetail && 'has-detail')}>
            <aside className="card split__tree">
                <ModuleTree {...treeProps} label={labels.tree} />
            </aside>

            {/* khung ngoài lo ẩn / hiện: class grid của Tailwind đè được display: none của .split__list */}
            <div className="split__list">
                <section className="card grid gap-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="field flex-1 basis-[240px]">
                            <Label htmlFor="asset-q">
                                {t('common.search')}
                            </Label>
                            <Input
                                id="asset-q"
                                type="search"
                                value={q}
                                maxLength={100}
                                placeholder={labels.search}
                                onChange={(e) => setQ(e.target.value)}
                                onKeyDown={(e) =>
                                    e.key === 'Enter' && apply({ q })
                                }
                            />
                        </div>
                        {filterKeys.length > 0 && (
                            <Button
                                variant="outline"
                                aria-expanded={showFilters}
                                aria-controls="asset-filters"
                                data-test="toggle-filters"
                                onClick={() => setShowFilters((s) => !s)}
                            >
                                <ListFilter />
                                {t('assets.filters')}
                                {active > 0 && ` (${active})`}
                            </Button>
                        )}
                        {filtered && (
                            <Button
                                variant="ghost"
                                onClick={reset}
                                data-test="clear-filters"
                            >
                                <FilterX />
                                {t('audit.clear')}
                            </Button>
                        )}
                        {exportable && (
                            <ExportMenu url={url} filters={filters} />
                        )}
                    </div>
                    <ModuleSelects {...treeProps} groupTitle={labels.group} />
                    <div
                        id="asset-filters"
                        className="filters__grid items-start"
                        hidden={!showFilters}
                    >
                        {filterFields(apply)}
                    </div>
                    <p className="muted" data-test="summary" aria-live="polite">
                        {t('assets.total', {
                            count: formatNumber(items.total, locale),
                        })}
                        {summary}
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
                        <div className="table-wrap" ref={list}>
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th scope="col">{labels.item}</th>
                                        {columns.map((c, i) => (
                                            <th
                                                key={c.label}
                                                scope="col"
                                                className={columnClass(
                                                    i,
                                                    c.wide,
                                                    hasDetail,
                                                )}
                                            >
                                                {c.label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                {/* chỉ bắt phím mũi tên để đi giữa các link bên trong */}
                                <tbody onKeyDown={onKeyDown}>
                                    {items.data.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="cursor-pointer"
                                            aria-selected={
                                                row.key === filters.open
                                            }
                                            onClick={(e) => {
                                                // link tự xử lý (kể cả mở tab mới); phần còn lại của dòng cũng mở mục
                                                if (
                                                    !(
                                                        e.target as HTMLElement
                                                    ).closest('a')
                                                ) {
                                                    open(row.key);
                                                }
                                            }}
                                        >
                                            <td className="w-full">
                                                <Link
                                                    href={openUrl(row.key)}
                                                    only={['filters', 'item']}
                                                    preserveState
                                                    preserveScroll
                                                    replace={hasDetail}
                                                    data-key={row.key}
                                                    className="grid gap-1 text-[var(--text)] no-underline"
                                                >
                                                    <span className="flex flex-wrap items-center gap-2">
                                                        <span className="code-chip">
                                                            {row.key}
                                                        </span>
                                                        {badges?.(row)}
                                                    </span>
                                                    <Markdown
                                                        inline
                                                        text={row.title}
                                                    />
                                                </Link>
                                            </td>
                                            {cells(row).map((cell, i) => (
                                                <td
                                                    key={columns[i].label}
                                                    className={columnClass(
                                                        i,
                                                        columns[i].wide,
                                                        hasDetail,
                                                    )}
                                                >
                                                    {cell}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <Pager page={items} />
                </section>
            </div>

            {hasDetail && <div className="split__detail">{detail}</div>}
        </div>
    );
}

/** Cột đầu luôn còn; cột phụ ẩn dần ở màn hẹp và khi đã mở chi tiết */
function columnClass(
    index: number,
    wide: Wide | undefined,
    hasDetail: boolean,
): string {
    if (wide) {
        return cn(
            'hidden',
            !hasDetail &&
                (wide === 'widest' ? '2xl:table-cell' : 'lg:table-cell'),
        );
    }

    return index === 0 ? 'hidden sm:table-cell' : 'hidden md:table-cell';
}

type Tab = 'content' | 'versions' | 'history';

/** Ngăn chi tiết: mã, tên, nhãn trạng thái; ba tab Nội dung, Phiên bản, Lịch sử */
export function AssetDetail({
    project,
    type,
    item,
    closeUrl,
    badges,
    children,
}: {
    project: string;
    type: Exclude<HistoryType, 'work_item' | 'test_run'>;
    item: { id: number; key: string; title: string | null; version: number };
    closeUrl: string;
    badges: ReactNode;
    children: ReactNode;
}) {
    const t = useT();
    const [tab, setTab] = useState<Tab>('content');
    const [copied, copy] = useClipboard();
    const root = useRef<HTMLElement>(null);

    // màn hẹp: chi tiết thay chỗ danh sách, đưa mắt về đầu mục
    useEffect(() => {
        if (window.matchMedia(NARROW).matches) {
            root.current?.parentElement?.scrollIntoView({ block: 'start' });
        }
    }, []);

    const isCopied = copied === item.key;
    const tabs: [Tab, string][] = [
        ['content', t('assets.tab.content')],
        ['versions', t('assets.tab.versions', { count: item.version })],
        ['history', t('audit.history')],
    ];

    return (
        <article
            ref={root}
            className="card grid gap-5"
            aria-labelledby="asset-title"
            data-test="detail"
        >
            <header className="grid gap-3">
                <div className="flex items-start justify-between gap-3">
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="code-chip">{item.key}</span>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => void copy(item.key)}
                        >
                            {isCopied ? <Check /> : <Copy />}
                            {t(isCopied ? 'common.copied' : 'common.copy')}
                        </Button>
                    </span>
                    <Button
                        variant="neutral"
                        size="sm"
                        asChild
                        className="flex-none"
                    >
                        <Link
                            href={closeUrl}
                            only={['filters', 'item']}
                            preserveState
                            preserveScroll
                            replace
                            data-test="close-detail"
                        >
                            <X />
                            {t('common.close')}
                        </Link>
                    </Button>
                </div>
                <h2 id="asset-title" className="text-xl">
                    <Markdown inline text={item.title} />
                </h2>
                <div className="flex flex-wrap items-center gap-2">
                    {badges}
                </div>
            </header>
            <div className="tabs" role="tablist" aria-labelledby="asset-title">
                {tabs.map(([key, label]) => (
                    <button
                        key={key}
                        type="button"
                        role="tab"
                        id={`tab-${key}`}
                        className="tab"
                        aria-selected={tab === key}
                        aria-controls="asset-panel"
                        onClick={() => setTab(key)}
                    >
                        {label}
                    </button>
                ))}
            </div>
            <div
                id="asset-panel"
                role="tabpanel"
                aria-labelledby={`tab-${tab}`}
                className="grid gap-5"
            >
                {tab === 'content' && children}
                {tab === 'versions' && (
                    <VersionCompare
                        projectCode={project}
                        type={type}
                        id={item.id}
                    />
                )}
                {tab === 'history' && (
                    <HistoryList
                        projectCode={project}
                        type={type}
                        id={item.id}
                    />
                )}
            </div>
        </article>
    );
}

/** Một ô nhãn – giá trị trong .facts */
export function Fact({
    label,
    wide,
    children,
}: {
    label: string;
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div className={wide ? 'is-wide' : undefined}>
            <dt>{label}</dt>
            <dd>{children}</dd>
        </div>
    );
}

/** Một phần nội dung dài (Test Steps, Acceptance Criteria…) */
export function ContentSection({
    label,
    text,
}: {
    label: string;
    text: string | null;
}) {
    return (
        <section className="grid gap-2">
            <h3 className="text-base font-semibold text-[var(--muted)]">
                {label}
            </h3>
            <Markdown text={text} />
        </section>
    );
}
