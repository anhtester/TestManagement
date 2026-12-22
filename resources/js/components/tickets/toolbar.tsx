import { Link, router } from '@inertiajs/react';
import { FileInput, Plus, UserRound } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import ExportMenu from '@/components/export-menu';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import LabelManager from '@/components/tickets/label-manager';
import { useStatus } from '@/components/tickets/pills';
import StatusManager from '@/components/tickets/status-manager';
import TicketDialog from '@/components/tickets/ticket-dialog';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { handOver } from '@/lib/pending-files';
import { ticketPages } from '@/lib/project-tabs';
import type { ProjectAbilities } from '@/types/project';
import { SEVERITIES } from '@/types/run';
import { PRIORITIES, TICKET_TYPES } from '@/types/ticket';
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
    end,
}: {
    project: string;
    can: ProjectAbilities;
    context: TicketContext;
    /** Chỉ màn Danh sách lọc theo trạng thái */
    showStatus?: boolean;
    /** Nút bên phải thanh lọc: tuỳ chỉnh cột của màn Danh sách */
    end?: ReactNode;
}) {
    const t = useT();
    const status = useStatus();
    const { currentUrl, isCurrentUrl } = useCurrentUrl();
    const { filters } = context;
    const bugFiles = useRef<HTMLInputElement>(null);
    const [q, setQ] = useState(filters.q);
    const keys = [
        'type',
        ...(showStatus ? ['status'] : []),
        'assignee',
        'priority',
        'epic',
        'label',
        'module',
        'milestone',
        ...(showStatus ? ['state'] : []),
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
                        <StatusManager
                            project={project}
                            statuses={context.statuses}
                        />
                    )}
                    {can.manageModules && (
                        <LabelManager
                            project={project}
                            labels={context.labels}
                        />
                    )}
                    {can.import && (
                        <>
                            <input
                                ref={bugFiles}
                                type="file"
                                multiple
                                hidden
                                accept=".md"
                                data-test="bug-files"
                                onChange={(e) => {
                                    const files = [...(e.target.files ?? [])];
                                    e.target.value = ''; // chọn lại đúng file đó vẫn được

                                    if (files.length > 0) {
                                        handOver(files);
                                        router.visit(
                                            `/projects/${project}/imports/new`,
                                        );
                                    }
                                }}
                            />
                            <Button
                                variant="neutral"
                                data-test="import-bugs"
                                onClick={() => bugFiles.current?.click()}
                            >
                                <FileInput />
                                {t('tickets.import_bugs')}
                            </Button>
                        </>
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
                    onChange: setQ,
                    onSubmit: () => apply({ q }),
                }}
                active={active}
                onClear={
                    active > 0 || q !== ''
                        ? () => {
                              setQ('');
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
                    <Button
                        variant={mine ? 'soft' : 'neutral'}
                        aria-pressed={mine}
                        data-test="mine"
                        onClick={() => apply({ assignee: mine ? '' : 'me' })}
                    >
                        <UserRound />
                        {t('tickets.mine')}
                    </Button>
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
                        options={context.statuses.map(({ key }) => ({
                            value: key,
                            label: status(key).name,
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
                {showStatus && (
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
            </FilterBar>
        </section>
    );
}
