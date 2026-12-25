import { Head, router, useForm } from '@inertiajs/react';
import {
    ChartPie,
    FileQuestion,
    FileText,
    Image,
    Info,
    Paperclip,
    ScrollText,
    Trash,
    Trash2,
    Video,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import FilterSelect from '@/components/filter-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { DemoCard, WipeCard } from '@/components/data-reset';
import type { DataCounts } from '@/components/data-reset';
import { fileSize } from '@/components/tickets/attachments';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

const URL = '/admin/cleanup';

const ICONS = {
    reports: ChartPie,
    run_images: Image,
    run_videos: Video,
    run_files: FileText,
    ticket_files: Paperclip,
    trash: Trash,
    leftovers: FileQuestion,
    logs: ScrollText,
} satisfies Record<string, LucideIcon>;

type Group = keyof typeof ICONS;
type Usage = { count: number; size: number };
type Filters = Record<'project' | 'days' | 'milestones', string>;

/** Số lần chạy gần nhất được giữ report Allure, áp dụng cho mọi dự án */
function KeepForm({ keep }: { keep: number }) {
    const t = useT();
    const form = useForm({ keep: String(keep) });

    return (
        <form
            noValidate
            className="card grid gap-4"
            data-tour="cleanup-keep"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(`${URL}/settings`, { preserveScroll: true });
            }}
        >
            <div className="field max-w-md">
                <Label htmlFor="keep">{t('admin.cleanup.keep')}</Label>
                <div className="flex gap-3">
                    <Input
                        id="keep"
                        required
                        data-range="1-500"
                        inputMode="numeric"
                        maxLength={3}
                        className="w-28"
                        value={form.data.keep}
                        aria-invalid={form.errors.keep ? true : undefined}
                        onChange={(e) =>
                            form.setData(
                                'keep',
                                e.target.value.replace(/\D/g, ''),
                            )
                        }
                    />
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        data-test="save-keep"
                    >
                        {form.processing && <Spinner />}
                        {t('common.save')}
                    </Button>
                </div>
                <InputError message={form.errors.keep} />
            </div>
            <p className="muted">{t('admin.cleanup.keep_help')}</p>
        </form>
    );
}

/** Dọn dẹp dữ liệu: xem nhóm file nào chiếm chỗ, tích chọn, xoá hẳn */
export default function Cleanup({
    groups,
    filters,
    days,
    projects,
    keep,
    demo,
    counts,
}: {
    groups: Record<Group, Usage>;
    filters: Filters;
    days: number[];
    projects: { code: string; name: string }[];
    keep: number;
    demo: { code: string; name: string } | null;
    counts: DataCounts;
}) {
    const t = useT();
    const locale = useLocale();
    const [picked, setPicked] = useState<Group[]>([]);
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const names = Object.keys(ICONS) as Group[];
    const available = names.filter((g) => groups[g].count > 0);
    // đổi bộ lọc làm một nhóm hết file: bỏ khỏi lựa chọn
    const chosen = picked.filter((g) => groups[g].count > 0);
    const total = (list: Group[]): Usage => ({
        count: list.reduce((n, g) => n + groups[g].count, 0),
        size: list.reduce((n, g) => n + groups[g].size, 0),
    });
    const sum = total(chosen);
    const all = chosen.length === available.length && available.length > 0;
    const apply = (next: Partial<Filters>) =>
        router.get(
            URL,
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const toggle = (group: Group) =>
        setPicked(
            chosen.includes(group)
                ? chosen.filter((g) => g !== group)
                : [...chosen, group],
        );
    const words = {
        count: formatNumber(sum.count, locale),
        size: fileSize(sum.size, locale),
    };

    return (
        <>
            <Head title={t('nav.cleanup')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.cleanup')}
                    description={t('admin.cleanup.description')}
                />
                <div className="grid gap-5">
                    <div className="callout callout-blue">
                        <Info className="i" aria-hidden="true" />
                        <span>
                            <CodeText text={t('admin.cleanup.help')} />
                        </span>
                    </div>
                    <section className="card grid gap-5">
                        <div
                            className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                            data-tour="cleanup-filters"
                        >
                            <FilterSelect
                                id="cleanup-project"
                                label={t('admin.cleanup.project')}
                                searchable
                                value={filters.project}
                                options={projects.map((p) => ({
                                    value: p.code,
                                    label: `${p.code} · ${p.name}`,
                                }))}
                                onChange={(project) => apply({ project })}
                            />
                            <div className="field">
                                <Label htmlFor="cleanup-days">
                                    {t('admin.cleanup.age')}
                                </Label>
                                <Combobox
                                    id="cleanup-days"
                                    value={filters.days}
                                    options={days.map((n) => ({
                                        value: String(n),
                                        label:
                                            n === 0
                                                ? t('admin.cleanup.any_age')
                                                : t('admin.cleanup.older', {
                                                      count: n,
                                                  }),
                                    }))}
                                    onChange={(value) => apply({ days: value })}
                                />
                            </div>
                            <label className="flex items-center gap-3 self-end py-2">
                                <Checkbox
                                    checked={filters.milestones === ''}
                                    data-test="keep-milestones"
                                    onCheckedChange={(on) =>
                                        apply({
                                            milestones:
                                                on === true ? '' : 'include',
                                        })
                                    }
                                />
                                {t('admin.cleanup.keep_milestones')}
                            </label>
                        </div>
                        {available.length === 0 ? (
                            <div className="empty">
                                {t('admin.cleanup.empty')}
                            </div>
                        ) : (
                            <div data-tour="cleanup-groups">
                                <label className="flex items-center gap-3 border-b border-[var(--border)] pb-3 font-semibold">
                                    <Checkbox
                                        checked={
                                            all ||
                                            (chosen.length > 0 &&
                                                'indeterminate')
                                        }
                                        data-test="pick-all"
                                        onCheckedChange={() =>
                                            setPicked(all ? [] : available)
                                        }
                                    />
                                    {t('admin.cleanup.all')}
                                </label>
                                <ul>
                                    {names.map((group) => {
                                        const Icon = ICONS[group];
                                        const usage = groups[group];

                                        return (
                                            <li
                                                key={group}
                                                className="border-b border-[var(--border)] last:border-b-0"
                                            >
                                                <label
                                                    className="flex flex-wrap items-start gap-x-3 gap-y-1 py-4"
                                                    data-test={`group-${group}`}
                                                >
                                                    <Checkbox
                                                        className="mt-0.5"
                                                        disabled={
                                                            usage.count === 0
                                                        }
                                                        checked={chosen.includes(
                                                            group,
                                                        )}
                                                        onCheckedChange={() =>
                                                            toggle(group)
                                                        }
                                                    />
                                                    <Icon
                                                        className="mt-0.5 size-5 shrink-0 text-[var(--muted)]"
                                                        aria-hidden="true"
                                                    />
                                                    <span className="grid min-w-0 flex-1 basis-60 gap-1">
                                                        <strong>
                                                            {t(
                                                                `admin.cleanup.group.${group}`,
                                                            )}
                                                        </strong>
                                                        <span className="text-[var(--muted)]">
                                                            {t(
                                                                `admin.cleanup.group.${group}_help`,
                                                            )}
                                                        </span>
                                                    </span>
                                                    <span className="ml-auto grid justify-items-end whitespace-nowrap">
                                                        <strong>
                                                            {usage.count === 0
                                                                ? '—'
                                                                : fileSize(
                                                                      usage.size,
                                                                      locale,
                                                                  )}
                                                        </strong>
                                                        <span className="text-[var(--muted)]">
                                                            {t(
                                                                'admin.cleanup.files',
                                                                {
                                                                    count: formatNumber(
                                                                        usage.count,
                                                                        locale,
                                                                    ),
                                                                },
                                                            )}
                                                        </span>
                                                    </span>
                                                </label>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        )}
                        <div className="flex flex-wrap items-center justify-end gap-4">
                            <span className="muted" aria-live="polite">
                                {chosen.length > 0
                                    ? t('admin.cleanup.selected', words)
                                    : t('admin.cleanup.none_selected')}
                            </span>
                            <Button
                                variant="destructive"
                                disabled={chosen.length === 0 || busy}
                                data-test="clean"
                                onClick={() => setAsking(true)}
                            >
                                {busy ? <Spinner /> : <Trash2 />}
                                {t('admin.cleanup.clean')}
                            </Button>
                        </div>
                    </section>
                    <KeepForm keep={keep} />
                    <DemoCard demo={demo} />
                    <WipeCard counts={counts} />
                </div>
            </div>
            {asking && (
                <ConfirmDialog
                    title={t('admin.cleanup.confirm_title', words)}
                    description={t('admin.cleanup.confirm_help', {
                        groups: chosen
                            .map((g) => t(`admin.cleanup.group.${g}`))
                            .join(', '),
                    })}
                    confirm={t('admin.cleanup.clean')}
                    disabled={busy}
                    onClose={() => setAsking(false)}
                    onConfirm={() =>
                        router.delete(URL, {
                            data: {
                                groups: chosen,
                                ...Object.fromEntries(
                                    Object.entries(filters).filter(
                                        ([, value]) => value !== '',
                                    ),
                                ),
                            },
                            preserveScroll: true,
                            onStart: () => setBusy(true),
                            onSuccess: () => setPicked([]),
                            onFinish: () => {
                                setBusy(false);
                                setAsking(false);
                            },
                        })
                    }
                />
            )}
        </>
    );
}

Cleanup.layout = {
    breadcrumbs: [{ title: 'nav.cleanup', href: URL }],
};
