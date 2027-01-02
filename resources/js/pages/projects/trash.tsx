import DateTime from '@/components/date-time';
import { Head, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { ArchiveRestore, SearchX, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import ColumnMenu from '@/components/column-menu';
import ConfirmDialog from '@/components/confirm-dialog';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import { HistoryDialog } from '@/components/history-list';
import type { HistoryType } from '@/components/history-list';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { matches } from '@/lib/search';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Mục không có lịch sử riêng: comment, file, nhãn */
type ExtraType = 'comment' | 'attachment' | 'label';

type TrashItem = {
    type: HistoryType | ExtraType;
    id: number;
    key: string;
    title: string | null;
    deleted_at: string | null;
    purge_at: string | null;
    deleted_by: string | null;
    can_restore: boolean;
};

/** id: khoá dòng (loại + số), vì comment và file có thể trùng số */
type Row = Omit<TrashItem, 'id'> & { id: string; itemId: number };

const EXTRA: string[] = ['comment', 'attachment', 'label'];
const DAY = 86_400_000;

const restoreUrl = (project: string, item: Row) =>
    `/projects/${project}/trash/${item.type}/${item.itemId}/restore`;

/** Thùng rác (docs/PLAN.md mục 9.3): mục đã xoá giữ 30 ngày rồi xoá vĩnh viễn (chỉ còn ID). */
export default function ProjectTrash({
    project,
    can,
    items,
    days,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    items: TrashItem[];
    days: number;
}) {
    const t = useT();
    const locale = useLocale();
    const [q, setQ] = useState('');
    const [type, setType] = useState('');
    const [by, setBy] = useState('');
    const [picked, setPicked] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    /** Đang hỏi lại trước khi xoá vĩnh viễn: các mục, hoặc cả thùng rác */
    const [purging, setPurging] = useState<Row[] | 'all' | null>(null);
    const rows: Row[] = items.map((i) => ({
        ...i,
        id: `${i.type}-${i.id}`,
        itemId: i.id,
    }));
    const shown = rows.filter(
        (r) =>
            (type === '' || r.type === type) &&
            (by === '' || r.deleted_by === by) &&
            (q.trim() === '' ||
                matches(q, `${r.key} ${r.title ?? ''} ${r.deleted_by ?? ''}`)),
    );
    // PM, Admin xoá vĩnh viễn được mọi mục nên chọn được cả mục không phục hồi được
    const selectable = shown.filter((r) => r.can_restore || can.purgeTrash);
    const chosen = rows.filter((r) => picked.includes(r.id));
    const canRestore = chosen.filter((r) => r.can_restore);
    const allPicked =
        selectable.length > 0 && selectable.every((r) => picked.includes(r.id));
    const toggle = (key: string, on: boolean) =>
        setPicked(on ? [...picked, key] : picked.filter((x) => x !== key));
    const left = (item: Row) =>
        item.purge_at
            ? Math.max(
                  0,
                  Math.ceil((Date.parse(item.purge_at) - Date.now()) / DAY),
              )
            : null;

    const payload = (list: Row[]) =>
        list.map(({ type: kind, itemId }) => ({ type: kind, id: itemId }));

    const refused = (errors: Record<string, string>) =>
        toast.error(Object.values(errors)[0]);

    const purge = () => {
        const options = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: refused,
            onSuccess: () => {
                setPicked([]);
                setPurging(null);
            },
        };

        if (purging === 'all') {
            router.delete(`/projects/${project.code}/trash`, options);
        } else if (purging) {
            router.post(
                `/projects/${project.code}/trash/purge`,
                { items: payload(purging) },
                options,
            );
        }
    };

    const restoreMany = () =>
        router.post(
            `/projects/${project.code}/trash/restore`,
            {
                items: payload(canRestore),
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: refused,
                onSuccess: () => setPicked([]),
            },
        );

    const columns = useColumns<Row>('trash', [
        {
            id: 'item',
            sort: (item) => item.key,
            label: t('trash.item'),
            cell: (item) => (
                <div className="flex items-start gap-3">
                    {item.can_restore || can.purgeTrash ? (
                        <Checkbox
                            className="mt-0.5"
                            checked={picked.includes(item.id)}
                            aria-label={t('trash.select_one', {
                                key: item.key,
                            })}
                            onCheckedChange={(on) =>
                                toggle(item.id, on === true)
                            }
                        />
                    ) : (
                        <span className="w-5 flex-none" />
                    )}
                    <div className="grid min-w-0 gap-1">
                        <span className="flex flex-wrap items-center gap-2">
                            <span className="code-chip">{item.key}</span>
                            <span className="tag">
                                {t(`trash.type.${item.type}`)}
                            </span>
                        </span>
                        {item.title && (
                            <span className="break-words">
                                <CodeText text={item.title} />
                            </span>
                        )}
                    </div>
                </div>
            ),
        },
        {
            id: 'deleted',
            sort: (item) => item.deleted_at,
            sortFirst: 'desc',
            label: t('trash.deleted'),
            cell: (item) => (
                <>
                    <DateTime iso={item.deleted_at} />
                    {item.deleted_by && (
                        <span className="block text-[var(--muted)]">
                            {item.deleted_by}
                        </span>
                    )}
                </>
            ),
        },
        {
            id: 'purge',
            sort: (item) => item.purge_at,
            label: t('trash.purge_at'),
            cell: (item) => (
                <>
                    {item.purge_at ? formatDate(item.purge_at, locale) : '-'}
                    {left(item) !== null && (
                        <span
                            className={`block ${left(item)! <= 3 ? 'font-semibold text-[var(--fail)]' : 'text-[var(--muted)]'}`}
                        >
                            {t('trash.days_left', {
                                count: formatNumber(left(item)!, locale),
                            })}
                        </span>
                    )}
                </>
            ),
        },
        {
            id: 'actions',
            label: t('common.actions'),
            headClass: 'text-right',
            cell: (item) => (
                <div className="flex flex-wrap justify-end gap-2">
                    {!EXTRA.includes(item.type) && (
                        <HistoryDialog
                            projectCode={project.code}
                            type={item.type as HistoryType}
                            id={item.itemId}
                            itemKey={item.key}
                        />
                    )}
                    {item.can_restore && (
                        <Button
                            variant="ghost-success"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    restoreUrl(project.code, item),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <ArchiveRestore />
                            {t('trash.restore')}
                        </Button>
                    )}
                    {can.purgeTrash && (
                        <Button
                            variant="ghost-danger"
                            size="sm"
                            data-test="purge-one"
                            onClick={() => setPurging([item])}
                        >
                            <Trash2 />
                            {t('trash.purge')}
                        </Button>
                    )}
                </div>
            ),
        },
    ]);

    const types = [...new Set(rows.map((r) => r.type))];
    const people = [
        ...new Set(rows.flatMap((r) => (r.deleted_by ? [r.deleted_by] : []))),
    ].sort();

    return (
        <>
            <Head title={`${t('projects.tab.trash')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <section className="card grid gap-4">
                    <p className="muted">
                        {t(
                            can.manageTrash
                                ? 'trash.help_all'
                                : 'trash.help_own',
                            { days },
                        )}
                    </p>
                    {items.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-slate"
                                aria-hidden="true"
                            >
                                <Trash2 />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('trash.empty')}
                            </strong>
                        </div>
                    ) : (
                        <>
                            <FilterBar
                                id="trash"
                                search={{
                                    id: 'trash-q',
                                    value: q,
                                    placeholder: t('trash.search'),
                                    onChange: setQ,
                                }}
                                active={[type, by].filter(Boolean).length}
                                onClear={
                                    q || type || by
                                        ? () => {
                                              setQ('');
                                              setType('');
                                              setBy('');
                                          }
                                        : undefined
                                }
                                end={
                                    <>
                                        <ColumnMenu columns={columns} />
                                        {canRestore.length > 0 && (
                                            <Button
                                                variant="success"
                                                disabled={busy}
                                                onClick={restoreMany}
                                                data-test="restore-selected"
                                            >
                                                <ArchiveRestore />
                                                {t('trash.restore_selected', {
                                                    count: formatNumber(
                                                        canRestore.length,
                                                        locale,
                                                    ),
                                                })}
                                            </Button>
                                        )}
                                        {can.purgeTrash && (
                                            <Button
                                                variant="ghost-danger"
                                                disabled={busy}
                                                onClick={() =>
                                                    setPurging(
                                                        chosen.length > 0
                                                            ? chosen
                                                            : 'all',
                                                    )
                                                }
                                                data-test={
                                                    chosen.length > 0
                                                        ? 'purge-selected'
                                                        : 'trash-clear'
                                                }
                                            >
                                                <Trash2 />
                                                {chosen.length > 0
                                                    ? t(
                                                          'trash.purge_selected',
                                                          {
                                                              count: formatNumber(
                                                                  chosen.length,
                                                                  locale,
                                                              ),
                                                          },
                                                      )
                                                    : t('trash.clear')}
                                            </Button>
                                        )}
                                    </>
                                }
                            >
                                <FilterSelect
                                    id="trash-type"
                                    label={t('trash.filter_type')}
                                    value={type}
                                    options={types.map((value) => ({
                                        value,
                                        label: t(`trash.type.${value}`),
                                    }))}
                                    onChange={setType}
                                />
                                {can.manageTrash && (
                                    <FilterSelect
                                        id="trash-by"
                                        searchable
                                        label={t('trash.filter_by')}
                                        value={by}
                                        options={people.map((value) => ({
                                            value,
                                            label: value,
                                        }))}
                                        onChange={setBy}
                                    />
                                )}
                            </FilterBar>
                            {selectable.length > 0 && (
                                <label className="check justify-self-start">
                                    <Checkbox
                                        checked={allPicked}
                                        data-test="select-all"
                                        onCheckedChange={(on) =>
                                            setPicked(
                                                on === true
                                                    ? [
                                                          ...new Set([
                                                              ...picked,
                                                              ...selectable.map(
                                                                  (r) => r.id,
                                                              ),
                                                          ]),
                                                      ]
                                                    : picked.filter(
                                                          (key) =>
                                                              !selectable.some(
                                                                  (r) =>
                                                                      r.id ===
                                                                      key,
                                                              ),
                                                      ),
                                            )
                                        }
                                    />
                                    <span>{t('trash.select_all')}</span>
                                </label>
                            )}
                            {shown.length === 0 ? (
                                <div className="empty">
                                    <span
                                        className="stat__icon tone-slate"
                                        aria-hidden="true"
                                    >
                                        <SearchX />
                                    </span>
                                    <span>{t('trash.none_match')}</span>
                                </div>
                            ) : (
                                <DataTable
                                    columns={columns}
                                    rows={shown}
                                    minWidth={760}
                                    data-test="trash-rows"
                                />
                            )}
                        </>
                    )}
                </section>
                {purging && (
                    <ConfirmDialog
                        title={
                            purging === 'all'
                                ? t('trash.clear')
                                : t('trash.purge_title', {
                                      count: formatNumber(
                                          purging.length,
                                          locale,
                                      ),
                                  })
                        }
                        description={t(
                            purging === 'all'
                                ? 'trash.clear_text'
                                : 'trash.purge_text',
                        )}
                        confirm={t(
                            purging === 'all' ? 'trash.clear' : 'trash.purge',
                        )}
                        disabled={busy}
                        onConfirm={purge}
                        onClose={() => setPurging(null)}
                    />
                )}
            </ProjectLayout>
        </>
    );
}

ProjectTrash.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
