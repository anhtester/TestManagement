import { Link, router } from '@inertiajs/react';
import {
    CircleDashed,
    Columns3,
    Plus,
    Settings2,
    Shapes,
    Tags,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { severityIcon } from '@/components/runs/pills';
import { levelIcon, platformIcon } from '@/components/asset-pills';
import ExportMenu from '@/components/export-menu';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import LabelManager from '@/components/tickets/label-manager';
import PeopleFilter from '@/components/tickets/people-filter';
import {
    useStatus,
    useTypeOptions,
    statusIcon,
} from '@/components/tickets/pills';
import SavedFilters from '@/components/tickets/saved-filters';
import StatusManager from '@/components/tickets/status-manager';
import TicketDialog from '@/components/tickets/ticket-dialog';
import TypeManager from '@/components/tickets/type-manager';
import MoreMenu from '@/components/more-menu';
import ImportButton from '@/components/import-button';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { ticketPages } from '@/lib/project-tabs';
import type { ProjectAbilities } from '@/types/project';
import { SEVERITIES } from '@/types/run';
import { PRIORITIES, TICKET_TYPES } from '@/types/ticket';
import type { TicketContext } from '@/types/ticket';
import { useSearchBox } from '@/hooks/use-search-box';
import { useSort } from '@/hooks/use-sort';

/** 12 tháng gần đây, mới trước: 2026-12, 2026-11… */
const recentMonths = (count: number) => {
    const now = new Date();

    return Array.from({ length: count }, (_, i) => {
        const day = new Date(
            // tháng theo giờ của người dùng, mốc UTC chỉ để khỏi lệch khi đổi thành chữ
            Date.UTC(now.getFullYear(), now.getMonth() - i),
        );

        return day.toISOString().slice(0, 7);
    });
};

/** Mã đang có bug, thêm mã đang lọc (link mở từ nơi khác) và lựa chọn "chưa gắn" */
const sources = (keys: string[], current: string, none: string) => [
    { value: 'none', label: none },
    ...[...new Set([...keys, current])]
        .filter((key) => key !== '' && key !== 'none')
        .map((value) => ({ value, label: value })),
];

/** Việc chỉ làm lúc dựng dự án: gom vào một menu */
const SETUP = [
    { id: 'statuses', icon: Columns3, label: 'tickets.statuses' },
    { id: 'types', icon: Shapes, label: 'tickets.types' },
    { id: 'labels', icon: Tags, label: 'tickets.labels' },
] as const;

/**
 * Thanh trên của Kanban, Backlog, Danh sách: chuyển màn (giữ bộ lọc), tìm, lọc, nhãn, tạo ticket.
 * Bộ lọc nằm trên địa chỉ trang nên gửi link là người khác thấy đúng như vậy.
 */
export default function TicketToolbar({
    project,
    can,
    context,
    showStatus = false,
    quick,
    end,
}: {
    project: string;
    can: ProjectAbilities;
    context: TicketContext;
    /** Chỉ màn Danh sách lọc theo trạng thái */
    showStatus?: boolean;
    /** Nút lọc nhanh riêng của màn */
    quick?: ReactNode;
    /** Nút bên phải thanh lọc: tuỳ chỉnh cột của màn Danh sách */
    end?: ReactNode;
}) {
    const t = useT();
    const status = useStatus();
    const typeOptions = useTypeOptions();
    const { currentUrl, isCurrentUrl } = useCurrentUrl();
    const { filters } = context;
    const keys = [
        'type',
        ...(showStatus ? ['status'] : []),
        'assignee',
        'priority',
        'epic',
        'label',
        'module',
        'milestone',
        'release',
        'state',
        'due',
        'severity',
        'confirm',
        'platform',
        'tc_id',
        'req_id',
        'defect',
        'found',
        'resolved',
    ];
    /** Bộ lọc của báo cáo: màn Danh sách luôn có; Kanban, Backlog chỉ hiện khi đang bật, để không lọc ngầm */
    const shows = (key: string) => showStatus || filters[key] !== '';
    const months = [
        ...new Set([
            ...recentMonths(12),
            ...[filters.found, filters.resolved].filter(Boolean),
        ]),
    ].map((value) => ({ value, label: value.split('-').reverse().join('/') }));
    const active = keys.filter((k) => filters[k] !== '').length;
    const only = (values: Record<string, string>) =>
        Object.fromEntries(Object.entries(values).filter(([, v]) => v !== ''));
    const sort = useSort();
    const visit = (next: Record<string, string>) =>
        router.get(currentUrl, only({ ...filters, ...sort.params, ...next }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    const search = useSearchBox(filters.q, (q) => visit({ q }));
    const q = search.q;
    const query = (next: Record<string, string>) =>
        only({ ...filters, q, ...next });
    const apply = (next: Record<string, string>) => {
        search.send(next.q ?? q);
        visit({ q, ...next });
    };

    const kept = new URLSearchParams(query({ status: '' })).toString();
    /** Kanban, Backlog không lọc theo trạng thái nên không lưu nó */
    const current = only({ ...filters, ...(showStatus ? {} : { status: '' }) });
    const applySaved = (saved: Record<string, string>) => {
        if (saved.status && !showStatus) {
            router.get(`/projects/${project}/tickets/list`, saved);

            return;
        }

        apply({
            ...Object.fromEntries(keys.map((k) => [k, ''])),
            q: '',
            ...saved,
        });
    };
    const mine = filters.assignee === 'me';
    const [setup, setSetup] = useState<(typeof SETUP)[number]['id'] | null>(
        null,
    );
    const closeSetup = () => setSetup(null);
    const unfinished = filters.state === 'open';

    return (
        <section className="card grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <nav className="seg" aria-label={t('tickets.views')}>
                    {ticketPages(project).map(({ href, label, icon: Icon }) => (
                        <Link
                            key={href}
                            href={kept ? `${href}?${kept}` : href}
                            aria-current={
                                isCurrentUrl(href) ? 'page' : undefined
                            }
                        >
                            <Icon
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {t(label)}
                        </Link>
                    ))}
                </nav>
                <div className="flex flex-wrap items-center gap-2">
                    {can.manageModules && (
                        <MoreMenu
                            test="ticket-setup"
                            tour="ticket-types"
                            icon={<Settings2 />}
                            label={t('tickets.setup')}
                        >
                            {SETUP.map(({ id, icon: Icon, label }) => (
                                <DropdownMenuItem
                                    key={id}
                                    data-test={id}
                                    onSelect={() => setSetup(id)}
                                >
                                    <Icon />
                                    {t(label)}
                                </DropdownMenuItem>
                            ))}
                        </MoreMenu>
                    )}
                    {setup === 'statuses' && (
                        <StatusManager
                            project={project}
                            statuses={context.statuses}
                            onClose={closeSetup}
                        />
                    )}
                    {setup === 'types' && (
                        <TypeManager
                            project={project}
                            types={context.ticketTypes}
                            onClose={closeSetup}
                        />
                    )}
                    {setup === 'labels' && (
                        <LabelManager
                            project={project}
                            labels={context.labels}
                            onClose={closeSetup}
                        />
                    )}
                    {can.import && (
                        <ImportButton
                            variant="neutral"
                            label={t('tickets.import_bugs')}
                            help={t('imports.in.bugs')}
                            accept=".md"
                        />
                    )}
                    <TicketDialog
                        project={project}
                        context={context}
                        trigger={
                            <Button data-test="new-ticket">
                                <Plus />
                                {t('tickets.create')}
                            </Button>
                        }
                    />
                </div>
            </div>
            <FilterBar
                id="tickets"
                search={{
                    id: 'ticket-q',
                    value: q,
                    placeholder: t('tickets.search'),
                    onChange: search.type,
                    onSubmit: () => apply({ q }),
                }}
                active={active}
                onClear={
                    active > 0 || q !== ''
                        ? () => {
                              apply({
                                  q: '',
                                  ...Object.fromEntries(
                                      keys.map((k) => [k, '']),
                                  ),
                              });
                          }
                        : undefined
                }
                quick={
                    <>
                        <PeopleFilter
                            members={context.members}
                            value={filters.assignee}
                            onChange={(assignee) => apply({ assignee })}
                        />
                        <Button
                            variant={mine ? 'soft' : 'neutral'}
                            aria-pressed={mine}
                            data-test="mine"
                            onClick={() =>
                                apply({ assignee: mine ? '' : 'me' })
                            }
                        >
                            <UserRound />
                            {t('tickets.mine')}
                        </Button>
                        {showStatus && (
                            <Button
                                variant={unfinished ? 'soft' : 'neutral'}
                                aria-pressed={unfinished}
                                data-test="unfinished"
                                onClick={() =>
                                    apply({ state: unfinished ? '' : 'open' })
                                }
                            >
                                <CircleDashed />
                                {t('tickets.unfinished')}
                            </Button>
                        )}
                        {quick}
                        <SavedFilters
                            project={project}
                            saved={context.savedFilters}
                            current={current}
                            onApply={applySaved}
                        />
                    </>
                }
                end={
                    <>
                        {end}
                        <ExportMenu
                            url={`/projects/${project}/tickets`}
                            filters={filters}
                            secondary
                            formats={['xlsx', 'csv', 'md']}
                            labels="export.tickets"
                        />
                    </>
                }
            >
                <FilterSelect
                    id="f-type"
                    label={t('audit.field.type')}
                    value={filters.type}
                    options={typeOptions([
                        ...TICKET_TYPES,
                        ...context.ticketTypes.map((c) => c.key),
                    ])}
                    onChange={(type) => apply({ type })}
                />
                {showStatus && (
                    <FilterSelect
                        id="f-status"
                        label={t('audit.field.status')}
                        value={filters.status}
                        options={context.statuses.map(({ key }) => ({
                            value: key,
                            label: status(key).name,
                            icon: statusIcon(status(key)),
                        }))}
                        onChange={(status) => apply({ status })}
                    />
                )}
                <FilterSelect
                    id="f-assignee"
                    searchable
                    label={t('audit.field.assignee_id')}
                    value={filters.assignee}
                    options={[
                        { value: 'me', label: t('tickets.me') },
                        { value: 'none', label: t('tickets.unassigned') },
                        ...context.members.map((m) => personOption(m, t)),
                    ]}
                    onChange={(assignee) => apply({ assignee })}
                />
                <FilterSelect
                    id="f-priority"
                    label={t('audit.field.priority')}
                    value={filters.priority}
                    options={PRIORITIES.map((value) => ({
                        value,
                        label: t(`assets.level.${value}`),
                        icon: levelIcon(value),
                    }))}
                    onChange={(priority) => apply({ priority })}
                />
                <FilterSelect
                    id="f-epic"
                    searchable
                    label={t('tickets.type.epic')}
                    value={filters.epic}
                    options={[
                        { value: 'none', label: t('tickets.no_epic') },
                        ...context.epics.map((e) => ({
                            value: String(e.number),
                            label: `${e.key} · ${e.title ?? ''}`,
                        })),
                    ]}
                    onChange={(epic) => apply({ epic })}
                />
                <FilterSelect
                    id="f-label"
                    searchable
                    label={t('tickets.labels')}
                    value={filters.label}
                    options={context.labels.map((l) => ({
                        value: String(l.id),
                        label: l.name,
                    }))}
                    onChange={(label) => apply({ label })}
                />
                <FilterSelect
                    id="f-module"
                    searchable
                    label={t('assets.module')}
                    value={filters.module}
                    options={[
                        { value: 'none', label: t('reports.no_module') },
                        ...context.modules.map((m) => ({
                            value: m.prefix,
                            label: `${m.prefix} · ${m.name}`,
                        })),
                    ]}
                    onChange={(module) => apply({ module })}
                />
                {context.milestones.length > 0 && (
                    <FilterSelect
                        id="f-milestone"
                        searchable
                        label={t('audit.field.milestone_id')}
                        value={filters.milestone}
                        options={[
                            { value: 'none', label: t('tickets.no_milestone') },
                            ...context.milestones.map((m) => ({
                                value: m.slug,
                                label: m.name,
                            })),
                        ]}
                        onChange={(milestone) => apply({ milestone })}
                    />
                )}
                {filters.release !== '' && (
                    <FilterSelect
                        id="f-release"
                        label={t('tickets.release_scope')}
                        value={filters.release}
                        options={context.milestones.map((m) => ({
                            value: m.slug,
                            label: m.name,
                        }))}
                        onChange={(release) => apply({ release })}
                    />
                )}
                {shows('state') && (
                    <FilterSelect
                        id="f-state"
                        label={t('tickets.state')}
                        value={filters.state}
                        options={['open', 'closed'].map((value) => ({
                            value,
                            label: t(`tickets.state.${value}`),
                        }))}
                        onChange={(state) => apply({ state })}
                    />
                )}
                <FilterSelect
                    id="f-severity"
                    label="Severity"
                    value={filters.severity}
                    options={[
                        ...SEVERITIES.map((value) => ({
                            value: value as string,
                            label: t(`bugs.severity.${value}`),
                            icon: severityIcon(value),
                        })),
                        { value: 'none', label: t('tickets.no_severity') },
                    ]}
                    onChange={(severity) => apply({ severity })}
                />
                <FilterSelect
                    id="f-confirm"
                    label={t('bugs.by_ai')}
                    value={filters.confirm}
                    options={[
                        { value: 'waiting', label: t('bugs.unconfirmed') },
                    ]}
                    onChange={(confirm) => apply({ confirm })}
                />
                {shows('due') && (
                    <FilterSelect
                        id="f-due"
                        label={t('audit.field.due_date')}
                        value={filters.due}
                        options={[
                            { value: 'overdue', label: t('tickets.overdue') },
                        ]}
                        onChange={(due) => apply({ due })}
                    />
                )}
                {shows('platform') && (
                    <FilterSelect
                        id="f-platform"
                        label={t('tickets.bug_platform')}
                        value={filters.platform}
                        options={['web', 'mobile', 'api'].map((value) => ({
                            value,
                            label: t(`assets.platform.${value}`),
                            icon: platformIcon(value),
                        }))}
                        onChange={(platform) => apply({ platform })}
                    />
                )}
                {shows('tc_id') && (
                    <FilterSelect
                        id="f-tc"
                        searchable
                        label={t('tickets.bug_test_case')}
                        value={filters.tc_id}
                        options={sources(
                            context.bugSources.test_cases,
                            filters.tc_id,
                            t('reports.bugs_none_test_case'),
                        )}
                        onChange={(tc_id) => apply({ tc_id })}
                    />
                )}
                {shows('req_id') && (
                    <FilterSelect
                        id="f-req"
                        searchable
                        label={t('tickets.bug_requirement')}
                        value={filters.req_id}
                        options={sources(
                            context.bugSources.requirements,
                            filters.req_id,
                            t('reports.bugs_none_requirement'),
                        )}
                        onChange={(req_id) => apply({ req_id })}
                    />
                )}
                {shows('defect') && (
                    <FilterSelect
                        id="f-defect"
                        label={t('tickets.defect')}
                        value={filters.defect}
                        options={['real', 'old', 'not_fixed'].map((value) => ({
                            value,
                            label: t(`tickets.defect.${value}`),
                        }))}
                        onChange={(defect) => apply({ defect })}
                    />
                )}
                {shows('found') && (
                    <FilterSelect
                        id="f-found"
                        searchable
                        label={t('tickets.found_month')}
                        value={filters.found}
                        options={months}
                        onChange={(found) => apply({ found })}
                    />
                )}
                {shows('resolved') && (
                    <FilterSelect
                        id="f-resolved"
                        searchable
                        label={t('tickets.resolved_month')}
                        value={filters.resolved}
                        options={months}
                        onChange={(resolved) => apply({ resolved })}
                    />
                )}
            </FilterBar>
        </section>
    );
}
