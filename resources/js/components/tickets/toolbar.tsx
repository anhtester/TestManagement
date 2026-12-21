import { Link, router } from '@inertiajs/react';
import { FilterX, ListFilter, Plus, UserRound } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import FilterSelect from '@/components/filter-select';
import LabelManager from '@/components/tickets/label-manager';
import TicketDialog from '@/components/tickets/ticket-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { ticketPages } from '@/lib/project-tabs';
import type { ProjectAbilities } from '@/types/project';
import { SEVERITIES } from '@/types/run';
import { PRIORITIES, TICKET_STATUSES, TICKET_TYPES } from '@/types/ticket';
import type { TicketContext } from '@/types/ticket';

/** Chờ người dùng ngừng gõ rồi mới tìm */
const TYPING_MS = 350;

/**
 * Thanh trên của Kanban, Backlog, Danh sách: chuyển màn (giữ bộ lọc), tìm, lọc, nhãn, tạo ticket.
 * Bộ lọc nằm trên địa chỉ trang nên gửi link là người khác thấy đúng như vậy.
 */
export default function TicketToolbar({
    project,
    can,
    context,
    showStatus = false,
}: {
    project: string;
    can: ProjectAbilities;
    context: TicketContext;
    /** Chỉ màn Danh sách lọc theo trạng thái */
    showStatus?: boolean;
}) {
    const t = useT();
    const { currentUrl, isCurrentUrl } = useCurrentUrl();
    const { filters } = context;
    const [q, setQ] = useState(filters.q);
    const [open, setOpen] = useState(false);
    const keys = [
        'type',
        ...(showStatus ? ['status'] : []),
        'assignee',
        'priority',
        'epic',
        'label',
        'module',
        'severity',
        'confirm',
    ];
    const active = keys.filter((k) => filters[k] !== '').length;
    const query = (next: Record<string, string>) =>
        Object.fromEntries(
            Object.entries({ ...filters, q, ...next }).filter(
                ([, v]) => v !== '',
            ),
        );
    const apply = (next: Record<string, string>) =>
        router.get(currentUrl, query(next), {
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

    const kept = new URLSearchParams(query({ status: '' })).toString();
    const mine = filters.assignee === 'me';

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
                        <LabelManager
                            project={project}
                            labels={context.labels}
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
            <div className="flex flex-wrap items-end gap-3">
                <div className="field flex-1 basis-[240px]">
                    <Label htmlFor="ticket-q">{t('common.search')}</Label>
                    <Input
                        id="ticket-q"
                        type="search"
                        value={q}
                        maxLength={100}
                        placeholder={t('tickets.search')}
                        onChange={(e) => setQ(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && apply({ q })}
                    />
                </div>
                <Button
                    variant={mine ? 'accent' : 'outline'}
                    aria-pressed={mine}
                    data-test="mine"
                    onClick={() => apply({ assignee: mine ? '' : 'me' })}
                >
                    <UserRound />
                    {t('tickets.mine')}
                </Button>
                <Button
                    variant="outline"
                    aria-expanded={open}
                    aria-controls="ticket-filters"
                    data-test="toggle-filters"
                    onClick={() => setOpen((s) => !s)}
                >
                    <ListFilter />
                    {t('assets.filters')}
                    {active > 0 && ` (${active})`}
                </Button>
                {(active > 0 || q !== '') && (
                    <Button
                        variant="ghost"
                        data-test="clear-filters"
                        onClick={() => {
                            setQ('');
                            apply({
                                q: '',
                                ...Object.fromEntries(keys.map((k) => [k, ''])),
                            });
                        }}
                    >
                        <FilterX />
                        {t('audit.clear')}
                    </Button>
                )}
            </div>
            <div
                id="ticket-filters"
                className="filters__grid items-start"
                hidden={!open}
            >
                <FilterSelect
                    id="f-type"
                    label={t('audit.field.type')}
                    value={filters.type}
                    options={TICKET_TYPES.map((value) => ({
                        value,
                        label: t(`tickets.type.${value}`),
                    }))}
                    onChange={(type) => apply({ type })}
                />
                {showStatus && (
                    <FilterSelect
                        id="f-status"
                        label={t('audit.field.status')}
                        value={filters.status}
                        options={TICKET_STATUSES.map((value) => ({
                            value,
                            label: t(`tickets.status.${value}`),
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
                        ...context.members.map((m) => ({
                            value: String(m.id),
                            label: m.name,
                        })),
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
                    options={context.modules.map((m) => ({
                        value: m.prefix,
                        label: `${m.prefix} · ${m.name}`,
                    }))}
                    onChange={(module) => apply({ module })}
                />
                <FilterSelect
                    id="f-severity"
                    label="Severity"
                    value={filters.severity}
                    options={SEVERITIES.map((value) => ({
                        value,
                        label: t(`bugs.severity.${value}`),
                    }))}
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
            </div>
        </section>
    );
}
