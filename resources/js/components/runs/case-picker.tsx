import { BadgeCheck } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { LevelDot, levelIcon } from '@/components/asset-pills';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import LoadState from '@/components/load-state';
import Markdown from '@/components/markdown';
import { OutcomeBadge } from '@/components/runs/pills';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useJson } from '@/hooks/use-json';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { OUTCOMES } from '@/types/run';
import type { Outcome } from '@/types/run';
import type { Level, Platform } from '@/types/asset';
import { PRIORITIES } from '@/types/ticket';
import type { ModuleRef } from '@/types/ticket';

type CaseOption = {
    id: number;
    key: string;
    title: string | null;
    priority: Level | null;
    module: string;
    last: Outcome | null;
};

/** review: 'approved' là chỉ lấy test case đã duyệt (như TestRail), mặc định lấy cả */
const EMPTY = {
    module: '',
    priority: '',
    round: '',
    tag: '',
    last: '',
    review: '',
    q: '',
};

/** Số dòng vẽ mỗi lượt: chọn được cả nghìn test case mà trang vẫn nhẹ */
const PAGE = 100;

function CaseList({
    url,
    value,
    onChange,
}: {
    url: string;
    value: Set<number>;
    onChange: (ids: Set<number>) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const { data, failed, retry } = useJson<CaseOption[]>(url);
    const [limit, setLimit] = useState(PAGE);

    if (data === null) {
        return (
            <LoadState
                failed={failed}
                error={t('runs.cases_failed')}
                onRetry={retry}
            />
        );
    }

    const chosen = data.filter((c) => value.has(c.id)).length;
    const all = data.length > 0 && chosen === data.length;
    const toggle = (ids: number[], on: boolean) => {
        const next = new Set(value);
        ids.forEach((id) => (on ? next.add(id) : next.delete(id)));
        onChange(next);
    };

    return (
        <div className="grid gap-3">
            <label className="check font-semibold">
                <Checkbox
                    checked={chosen > 0 && !all ? 'indeterminate' : all}
                    disabled={data.length === 0}
                    data-test="all-cases"
                    onCheckedChange={() =>
                        toggle(
                            data.map((c) => c.id),
                            !all,
                        )
                    }
                />
                <span>
                    {t('runs.select_all', {
                        count: formatNumber(data.length, locale),
                    })}
                </span>
            </label>
            {data.length === 0 ? (
                <div className="empty">{t('assets.no_match')}</div>
            ) : (
                <ul className="pick-list" data-test="cases">
                    {data.slice(0, limit).map((c) => (
                        <li key={c.id}>
                            <label className="pick-list__row">
                                <Checkbox
                                    checked={value.has(c.id)}
                                    onCheckedChange={(on) =>
                                        toggle([c.id], on === true)
                                    }
                                />
                                <span className="grid min-w-0 gap-1">
                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span className="code-chip">
                                            {c.key}
                                        </span>
                                        <LevelDot level={c.priority} />
                                        {c.last && (
                                            <OutcomeBadge result={c.last} />
                                        )}
                                    </span>
                                    <Markdown inline text={c.title} />
                                </span>
                            </label>
                        </li>
                    ))}
                    {data.length > limit && (
                        <li className="p-3 text-center">
                            <button
                                type="button"
                                className="btn btn-outline btn-sm"
                                onClick={() => setLimit((n) => n + PAGE)}
                            >
                                {t('imports.show_more', {
                                    count: formatNumber(
                                        Math.min(PAGE, data.length - limit),
                                        locale,
                                    ),
                                })}
                            </button>
                        </li>
                    )}
                </ul>
            )}
        </div>
    );
}

/** Chọn test case cho lần chạy: lọc rồi tích, hoặc tích tất cả kết quả lọc. Đổi bộ lọc không mất mục đã tích. */
export default function CasePicker({
    project,
    platform,
    modules,
    tags,
    exclude,
    value,
    onChange,
}: {
    project: string;
    platform: Platform;
    modules: ModuleRef[];
    tags?: string[];
    /** id lần chạy: bỏ những test case đã có trong đó */
    exclude?: number;
    value: Set<number>;
    onChange: (ids: Set<number>) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [filters, setFilters] = useState(EMPTY);
    const [q, setQ] = useState('');
    const set = (next: Partial<typeof EMPTY>) =>
        setFilters((f) => ({ ...f, ...next }));

    const active = Object.entries(filters).filter(
        ([key, value]) => key !== 'q' && key !== 'review' && value !== '',
    ).length;

    // tìm sau khi ngừng gõ
    useEffect(() => {
        const timer = setTimeout(() => setFilters((f) => ({ ...f, q })), 350);

        return () => clearTimeout(timer);
    }, [q]);

    const url = useMemo(() => {
        const query = Object.entries({
            ...filters,
            platform,
            exclude: exclude ? String(exclude) : '',
        }).filter(([, v]) => v !== '');

        return `/projects/${project}/runs/cases?${new URLSearchParams(query)}`;
    }, [filters, platform, exclude, project]);

    return (
        <div className="grid gap-4">
            <FilterBar
                id="cases"
                search={{
                    id: 'case-q',
                    value: q,
                    placeholder: t('assets.search_test_cases'),
                    onChange: setQ,
                    onSubmit: () => set({ q }),
                }}
                quick={
                    <Button
                        type="button"
                        variant={filters.review ? 'soft' : 'neutral'}
                        aria-pressed={filters.review !== ''}
                        data-test="approved-only"
                        onClick={() =>
                            set({ review: filters.review ? '' : 'approved' })
                        }
                    >
                        <BadgeCheck />
                        {t('runs.approved_only')}
                    </Button>
                }
                active={active}
                onClear={
                    active > 0 || q !== ''
                        ? () => {
                              setQ('');
                              setFilters(EMPTY);
                          }
                        : undefined
                }
            >
                <FilterSelect
                    id="case-module"
                    searchable
                    label={t('assets.module')}
                    value={filters.module}
                    options={modules
                        .filter((m) => m.has_cases !== false)
                        .map((m) => ({
                            value: m.prefix,
                            label: `${m.prefix} · ${m.name}`,
                        }))}
                    onChange={(module) => set({ module })}
                />
                <FilterSelect
                    id="case-last"
                    label={t('runs.last_result')}
                    value={filters.last}
                    options={[
                        { value: 'never', label: t('runs.outcome.untested') },
                        ...OUTCOMES.map((value) => ({
                            value,
                            label: t(`runs.outcome.${value}`),
                        })),
                    ]}
                    onChange={(last) => set({ last })}
                />
                <FilterSelect
                    id="case-priority"
                    label="Priority"
                    value={filters.priority}
                    options={PRIORITIES.map((value) => ({
                        value,
                        label: t(`assets.level.${value}`),
                        icon: levelIcon(value),
                    }))}
                    onChange={(priority) => set({ priority })}
                />
                <FilterSelect
                    id="case-round"
                    label={t('audit.field.round')}
                    value={filters.round}
                    options={['V1', 'V2', 'V3', 'V4'].map((value) => ({
                        value,
                        label: value,
                    }))}
                    onChange={(round) => set({ round })}
                />
                {tags && (
                    <FilterSelect
                        id="case-tag"
                        searchable
                        label="Tag"
                        value={filters.tag}
                        options={tags.map((value) => ({ value, label: value }))}
                        onChange={(tag) => set({ tag })}
                    />
                )}
            </FilterBar>
            <CaseList key={url} url={url} value={value} onChange={onChange} />
            <p className="muted" aria-live="polite" data-test="chosen">
                {t('runs.chosen', { count: formatNumber(value.size, locale) })}
            </p>
        </div>
    );
}
