import { Link, router, usePage } from '@inertiajs/react';
import {
    FileInput,
    PanelLeftClose,
    PanelLeftOpen,
    SearchX,
    X,
    TriangleAlert,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import CopyKey from '@/components/copy-key';
import BulkBar from '@/components/bulk-bar';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import ExportMenu from '@/components/export-menu';
import FilterBar from '@/components/filter-bar';
import { FoldHead, useFold } from '@/components/fold';
import ImportButton from '@/components/import-button';
import { HistoryList } from '@/components/history-list';
import type { HistoryType } from '@/components/history-list';
import Markdown from '@/components/markdown';
import { ModuleSelects, ModuleTree } from '@/components/module-tree';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import VersionCompare from '@/components/version-compare';
import TemplateLinks from '@/components/template-links';
import type { TemplateKind } from '@/components/template-links';
import { useColumns } from '@/hooks/use-columns';
import { useFilterVisit } from '@/hooks/use-filter-visit';
import { useSearchBox } from '@/hooks/use-search-box';
import { useStored } from '@/hooks/use-stored';
import type { Column } from '@/hooks/use-columns';
import { useSort } from '@/hooks/use-sort';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { AssetFilters, TreeModule } from '@/types/asset';

/** Dưới bề rộng này chi tiết thay chỗ danh sách (cùng ngưỡng với .split trong components.css) */
const NARROW = '(max-width: 1279px)';

export type AssetColumn<T> = Column<T> & { wide?: boolean };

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
        | 'requirements/risks'
        | 'requirements/documents',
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
    columns: extra,
    badges,
    filterFields,
    filterKeys,
    summary,
    labels,
    project,
    template,
    canImport,
    exportable = false,
    exportFormats,
    create,
    bulk,
    quick,
}: {
    url: string;
    filters: AssetFilters;
    tree: TreeModule[];
    items: Paginated<T>;
    detail: ReactNode;
    /** Các cột sau cột đầu; wide: chỉ hiện khi chưa mở chi tiết; wideOnly: mặc định chỉ hiện ở màn rất rộng */
    columns: AssetColumn<T>[];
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
    /** Mẫu file để tải; tài liệu tự do thì không có mẫu */
    template?: TemplateKind;
    canImport: boolean;
    /** Có nút Xuất (requirement, test case, AMB, RISK) */
    exportable?: boolean;
    /** Định dạng có thể xuất; mặc định Markdown, Excel, CSV */
    exportFormats?: ('md' | 'xlsx' | 'csv')[];
    /** Nút tạo mục mới ngay trên web: cạnh nút Xuất, và trong khung trống */
    create?: ReactNode;
    /**
     * Có thì mỗi dòng có ô tích để sửa hàng loạt (đợt 4): selected là câu "Đã chọn N …", actions là thanh thao tác.
     * Mục đã tích giữ nguyên khi sang trang khác hay đổi bộ lọc, tới khi Bỏ chọn hoặc áp dụng xong.
     */
    /** Hàng lọc nhanh dưới thanh lọc */
    quick?: ReactNode;
    bulk?: {
        selected: (count: number) => string;
        actions: (keys: string[], clear: () => void) => ReactNode;
    };
}) {
    const t = useT();
    const locale = useLocale();
    const active = filterKeys.filter((k) => filters[k] !== '').length;
    const list = useRef<HTMLDivElement>(null);
    const hasDetail = detail !== null;
    // thu gọn cột cây module để danh sách, chi tiết rộng hơn (người dùng yêu cầu 22-12-2026); nhớ trên trình duyệt
    const [treeStored, setTreeStored] = useStored('asset-tree-collapsed');
    const treeCollapsed = treeStored === true;
    // đang xem chi tiết: thu gọn luôn danh sách (và cây) để chi tiết rộng hết trang
    const fold = useFold('asset-list');
    const listFolded = hasDetail && fold.folded;
    const [picked, setPicked] = useState<Set<string>>(() => new Set());
    const clearPicked = () => setPicked(new Set());
    const pick = (keys: string[], on: boolean) =>
        setPicked((old) => {
            const next = new Set(old);
            keys.forEach((k) => (on ? next.add(k) : next.delete(k)));

            return next;
        });
    const pageKeys = items.data.map((row) => row.key);
    const pagePicked = pageKeys.filter((k) => picked.has(k)).length;

    const sort = useSort();
    const visitFilters = useFilterVisit();
    const visit = (next: Record<string, string>) =>
        visitFilters(
            url,
            { ...filters, ...sort.params },
            next,
            // mọi thứ tính theo bộ lọc; thiếu latest thì nút Chạy lại mục Fail chạy cả mục ngoài bộ lọc (L-77)
            ['filters', 'items', 'item', 'coverage', 'waiting', 'latest'],
        );
    const search = useSearchBox(filters.q, (q) => visit({ q }));
    const q = search.q;
    const apply = (next: Record<string, string>) => {
        search.send(next.q ?? q);
        visit({ q, ...next });
    };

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

    // mở từ link ở trang khác (Automation, báo cáo, tìm nhanh): dòng đang mở có thể nằm dưới màn hình, đưa nó vào tầm nhìn.
    // Chờ một nhịp vì Inertia cuộn trang về đầu ngay sau khi đổi trang; bấm thẳng vào dòng thì dòng đã thấy, không cuộn.
    useEffect(() => {
        if (!filters.open) {
            return;
        }

        const timer = setTimeout(() => {
            const row = list.current
                ?.querySelector(`[data-key="${CSS.escape(filters.open)}"]`)
                ?.closest('tr');
            const box = row?.getBoundingClientRect();

            // màn hẹp ẩn danh sách khi xem chi tiết: dòng không có chiều cao
            if (
                box?.height &&
                (box.top < 80 || box.bottom > window.innerHeight)
            ) {
                row?.scrollIntoView({ block: 'center' });
            }
        }, 100);

        return () => clearTimeout(timer);
    }, [filters.open, listFolded]);

    const openUrl = (key: string) =>
        `${url}?${new URLSearchParams(
            query({
                ...filters,
                ...sort.params,
                open: key,
                // đang ở trang 2 trở đi thì địa chỉ giữ số trang, tải lại không về trang 1
                page: items.current_page > 1 ? String(items.current_page) : '',
            }),
        )}`;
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
    const table = url.split('/').at(-1) ?? '';
    const columns = useColumns<T>(table, [
        {
            id: 'item',
            sort: true,
            label: labels.item,
            className: 'w-full',
            cell: (row) => (
                <span className="flex items-start gap-3">
                    {bulk && (
                        <Checkbox
                            className="mt-1 flex-none"
                            checked={picked.has(row.key)}
                            aria-label={t('assets.bulk.select', {
                                key: row.key,
                            })}
                            data-test="pick-row"
                            onCheckedChange={(on) =>
                                pick([row.key], on === true)
                            }
                        />
                    )}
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
                            <span
                                // REQ ID, TC ID nằm trọn một dòng; đường dẫn tài liệu dài thì được xuống dòng
                                className={cn(
                                    'code-chip',
                                    row.key.length > 24 && 'code-chip--wrap',
                                )}
                            >
                                {row.key}
                            </span>
                            {badges?.(row)}
                        </span>
                        <Markdown inline text={row.title} />
                    </Link>
                </span>
            ),
        },
        ...extra.map((c, i) => ({
            ...c,
            className: cn(
                c.className,
                c.wide && hasDetail
                    ? 'hidden'
                    : i === 0
                      ? 'hidden sm:table-cell'
                      : 'hidden md:table-cell',
            ),
        })),
    ]);
    // file tài liệu tự do phải có đường dẫn trong docs/ nên vẫn nhập ở trang Nhập dữ liệu
    const importer = (variant: 'default' | 'outline') =>
        canImport && template ? (
            <ImportButton
                variant={variant}
                help={t(`imports.in.${template}`)}
                templates={[template]}
            />
        ) : null;
    const isEmpty = tree.every((m) => m.count === 0);
    const reset = () => {
        search.send('');
        router.get(url, query({ open: filters.open, ...sort.params }), {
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
                    {create}
                    {canImport && (
                        <>
                            {importer(create ? 'outline' : 'default') ?? (
                                <Button
                                    asChild
                                    variant={create ? 'outline' : 'default'}
                                >
                                    <Link
                                        href={`/projects/${project}/imports/new`}
                                    >
                                        <FileInput />
                                        {t('imports.new')}
                                    </Link>
                                </Button>
                            )}
                            {template && (
                                <>
                                    <span>{t('imports.template_help')}</span>
                                    <TemplateLinks
                                        projectCode={project}
                                        kinds={[template]}
                                    />
                                </>
                            )}
                        </>
                    )}
                </div>
            </section>
        );
    }

    return (
        <div
            className={cn(
                'split',
                hasDetail && 'has-detail',
                treeCollapsed && 'tree-collapsed',
                listFolded && 'is-folded',
            )}
        >
            <aside className="card split__tree">
                {treeCollapsed ? (
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t('assets.tree_open', {
                            name: labels.tree,
                        })}
                        data-tip={t('assets.tree_open', { name: labels.tree })}
                        aria-expanded={false}
                        data-test="tree-toggle"
                        onClick={() => setTreeStored(null)}
                    >
                        <PanelLeftOpen />
                    </Button>
                ) : (
                    <>
                        <div className="split__tree-head">
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                aria-label={t('assets.tree_close', {
                                    name: labels.tree,
                                })}
                                data-tip={t('assets.tree_close', {
                                    name: labels.tree,
                                })}
                                aria-expanded
                                data-test="tree-toggle"
                                onClick={() => setTreeStored(true)}
                            >
                                <PanelLeftClose />
                            </Button>
                        </div>
                        <ModuleTree {...treeProps} label={labels.tree} />
                    </>
                )}
            </aside>

            {/* khung ngoài lo ẩn / hiện: class grid của Tailwind đè được display: none của .split__list */}
            <div className="split__list">
                {filters.open && !hasDetail && (
                    // mở từ một mã nhắc trong nội dung mà mục đó không có ở đây
                    <div
                        className="callout callout-amber mb-4"
                        role="status"
                        data-test="open-missing"
                    >
                        <TriangleAlert className="i" aria-hidden="true" />
                        <span>
                            {t('related.missing', { key: filters.open })}
                        </span>
                    </div>
                )}
                <section className="card fold grid gap-4">
                    <FoldHead fold={fold} name={t('assets.list')} />
                    <FilterBar
                        id={table}
                        search={{
                            id: 'asset-q',
                            value: q,
                            placeholder: labels.search,
                            onChange: search.type,
                            onSubmit: () => apply({ q }),
                        }}
                        active={active}
                        onClear={filtered ? reset : undefined}
                        end={
                            <>
                                {/* mở chi tiết thì danh sách tự gọn cột, không có gì để chỉnh */}
                                {!hasDetail && extra.length > 0 && (
                                    <ColumnMenu columns={columns} />
                                )}
                                {/* cột danh sách lúc này hẹp: Xuất, Nhập nhường chỗ cho các dòng, đóng chi tiết là hiện lại */}
                                {!hasDetail && exportable && (
                                    <ExportMenu
                                        url={url}
                                        filters={filters}
                                        secondary={!!create}
                                        formats={exportFormats}
                                    />
                                )}
                                {!hasDetail && importer('outline')}
                                {create}
                            </>
                        }
                    >
                        {filterKeys.length > 0 && filterFields(apply)}
                    </FilterBar>
                    {quick}
                    <ModuleSelects {...treeProps} groupTitle={labels.group} />
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        {bulk && items.data.length > 0 && (
                            <label className="check">
                                <Checkbox
                                    checked={
                                        pagePicked === 0
                                            ? false
                                            : pagePicked === pageKeys.length
                                              ? true
                                              : 'indeterminate'
                                    }
                                    data-test="pick-page"
                                    onCheckedChange={() =>
                                        pick(
                                            pageKeys,
                                            pagePicked !== pageKeys.length,
                                        )
                                    }
                                />
                                {t('assets.bulk.select_page')}
                            </label>
                        )}
                        <p
                            className="muted"
                            data-test="summary"
                            aria-live="polite"
                        >
                            {t('assets.total', {
                                count: formatNumber(items.total, locale),
                            })}
                            {summary}
                        </p>
                    </div>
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
                        <div ref={list}>
                            <DataTable
                                columns={columns}
                                rows={items.data}
                                minWidth={
                                    hasDetail ? 0 : 380 + extra.length * 120
                                }
                                compact
                                // chỉ bắt phím mũi tên để đi giữa các link bên trong
                                onKeyDown={onKeyDown}
                                rowProps={(row) => ({
                                    className: 'cursor-pointer',
                                    'data-checked':
                                        picked.has(row.key) || undefined,
                                    'aria-selected': row.key === filters.open,
                                    onClick: (e) => {
                                        // link tự xử lý (kể cả mở tab mới); phần còn lại của dòng cũng mở mục
                                        if (
                                            !(e.target as HTMLElement).closest(
                                                'a, button, label',
                                            )
                                        ) {
                                            open(row.key);
                                        }
                                    },
                                })}
                            />
                        </div>
                    )}
                    {bulk && (
                        <BulkBar<string>
                            label={bulk.selected(picked.size)}
                            count={picked.size}
                            total={items.total}
                            onSelectAll={(keys) => pick(keys, true)}
                            onClear={clearPicked}
                        >
                            {bulk.actions([...picked], clearPicked)}
                        </BulkBar>
                    )}
                    <Pager page={items} />
                </section>
            </div>

            {hasDetail && <div className="split__detail">{detail}</div>}
        </div>
    );
}

type Tab = 'content' | 'versions' | 'history';

/** Ngăn chi tiết: mã, tên, nhãn trạng thái; ba tab Nội dung, Phiên bản, Lịch sử */
export function AssetDetail({
    project,
    type,
    item,
    closeUrl,
    badges,
    actions,
    children,
}: {
    project: string;
    type: Extract<
        HistoryType,
        'requirement' | 'test_case' | 'module_note' | 'project_document'
    >;
    item: {
        id: number;
        key: string;
        title: string | null;
        version: number;
        updated_at?: string | null;
    };
    closeUrl: string;
    badges: ReactNode;
    /** Sửa, Deprecated, Xoá */
    actions?: ReactNode;
    children: ReactNode;
}) {
    const t = useT();
    const [tab, setTab] = useState<Tab>('content');
    const root = useRef<HTMLElement>(null);

    // màn hẹp: chi tiết thay chỗ danh sách, đưa mắt về đầu mục
    useEffect(() => {
        if (window.matchMedia(NARROW).matches) {
            root.current?.parentElement?.scrollIntoView({ block: 'start' });
        }
    }, []);

    const listPage = new URLSearchParams(usePage().url.split('?')[1]).get(
        'page',
    );
    // đóng chi tiết thì danh sách giữ nguyên trang và cột đang sắp
    const kept = new URLSearchParams({
        ...useSort().params,
        ...(listPage ? { page: listPage } : {}),
    }).toString();
    const close = kept
        ? `${closeUrl}${closeUrl.includes('?') ? '&' : '?'}${kept}`
        : closeUrl;
    // đổi nội dung hay trạng thái duyệt thì tab Lịch sử, Phiên bản đọc lại
    const revision = `${item.version}:${item.updated_at ?? ''}`;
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
                    <span className="flex min-h-[var(--control-sm)] flex-wrap items-center gap-2">
                        <CopyKey value={item.key} />
                    </span>
                    <Button
                        variant="neutral"
                        size="sm"
                        asChild
                        className="flex-none"
                    >
                        <Link
                            href={close}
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
                {actions && (
                    <div
                        className="flex flex-wrap items-center gap-2"
                        data-test="detail-actions"
                    >
                        {actions}
                    </div>
                )}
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
                        key={revision}
                        projectCode={project}
                        type={type}
                        id={item.id}
                    />
                )}
                {tab === 'history' && (
                    <HistoryList
                        key={revision}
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
/** Cột tài liệu có mà hệ thống chưa biết: giữ nguyên tên cột, mỗi cột một mục */
export function ExtraSections({
    extra,
}: {
    extra: Record<string, string> | null;
}) {
    return Object.entries(extra ?? {}).map(([name, text]) => (
        <ContentSection key={name} label={name} text={text} />
    ));
}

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
