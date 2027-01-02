import Related from '@/components/related';
import type { RelatedGroup } from '@/components/related';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Bell,
    BellOff,
    Bot,
    Link2,
    Pencil,
    Plus,
    Trash2,
    TriangleAlert,
    X,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import CopyKey from '@/components/copy-key';
import { assetUrl, Fact } from '@/components/asset-browser';
import {
    DeprecatedPill,
    LevelDot,
    PlatformLabel,
    RequirementStatusPill,
    levelIcon,
} from '@/components/asset-pills';
import ConfirmDialog from '@/components/confirm-dialog';
import MoreFields from '@/components/more-fields';
import { FoldHead, useFold } from '@/components/fold';
import type { Fold } from '@/components/fold';
import { cn } from '@/lib/utils';
import { HistoryList } from '@/components/history-list';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import Markdown from '@/components/markdown';
import BugBlock from '@/components/runs/bug-block';
import {
    OutcomeBadge,
    OutcomeLegend,
    ResultBar,
} from '@/components/runs/pills';
import TicketAttachments from '@/components/tickets/attachments';
import Block from '@/components/tickets/block';
import TicketComments from '@/components/tickets/comments';
import ExternalIssues from '@/components/tickets/external-issues';
import type {
    ExternalIssue,
    TrackerRef,
} from '@/components/tickets/external-issues';
import { CandidatePicker, MultiPicker } from '@/components/tickets/picker';
import {
    DueDate,
    LabelPill,
    PersonLabel,
    TicketStatusPill,
    useStatus,
    useStatusList,
    TypePill,
    useCustomTypes,
    statusIcon,
} from '@/components/tickets/pills';
import SecretWarning from '@/components/tickets/secret-warning';
import { TicketLine, ticketUrl } from '@/components/tickets/ticket-card';
import TicketDialog from '@/components/tickets/ticket-dialog';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { usePreferences } from '@/hooks/use-preferences';
import ProjectLayout from '@/layouts/project-layout';
import { editMarks } from '@/lib/changed-fields';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { ticketStart } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { BugInfo, RunStats } from '@/types/run';
import { PRIORITIES } from '@/types/ticket';
import type {
    EpicRef,
    Testing,
    TicketComments as TicketCommentList,
    TicketContext,
    TicketDetail,
    TicketLink,
    TicketType,
} from '@/types/ticket';

type Props = {
    project: ProjectSummary;
    ticket: TicketDetail;
    context: TicketContext;
};

const LINK_TYPES = [
    'relates',
    'blocks',
    'blocked_by',
    'duplicates',
    'duplicated_by',
] as const;

/** Tiêu đề và mô tả; bấm Sửa thì đổi thành ô nhập */
function Content({ project, ticket, context }: Props) {
    const t = useT();
    const [editing, setEditing] = useState(false);
    const form = useForm({
        title: ticket.title ?? '',
        description: ticket.description ?? '',
        mentions: [] as number[],
    });
    const errors = form.errors as Record<string, string | undefined>;

    // giá trị lúc bấm Sửa: chỉ gửi ô đã sửa, không ghi đè ô người khác vừa đổi
    const [initial, setInitial] = useState({ title: '', description: '' });
    const [marks, setMarks] = useState(ticket.seen);
    const submit = (accept = false) => {
        const { title, description, mentions } = form.data;

        if (title === initial.title && description === initial.description) {
            setEditing(false);

            return;
        }

        form.transform(() => ({
            ...(title !== initial.title ? { title } : {}),
            ...(description !== initial.description
                ? { description: description || null, mentions }
                : {}),
            ...editMarks(initial, { title, description }, marks),
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.patch(ticketUrl(project.code, ticket.number), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    if (!editing) {
        return (
            <>
                <div className="flex items-start justify-between gap-3">
                    <h2 className="min-w-0 text-2xl font-bold break-words">
                        {ticket.title}
                    </h2>
                    {ticket.can.edit && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="flex-none"
                            data-test="edit-ticket"
                            onClick={() => {
                                const now = {
                                    title: ticket.title ?? '',
                                    description: ticket.description ?? '',
                                };
                                setInitial(now);
                                setMarks(ticket.seen);
                                form.setData({ ...now, mentions: [] });
                                form.clearErrors();
                                setEditing(true);
                            }}
                        >
                            <Pencil />
                            {t('tickets.edit')}
                        </Button>
                    )}
                </div>
                <Block title={t('audit.field.description')}>
                    {ticket.description ? (
                        <Markdown
                            text={ticket.description}
                            mentions={context.members.map((m) => m.name)}
                        />
                    ) : (
                        <p className="muted">{t('tickets.no_description')}</p>
                    )}
                </Block>
            </>
        );
    }

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="field">
                <Label htmlFor="e-title">{t('audit.field.title')}</Label>
                <Textarea
                    id="e-title"
                    rows={1}
                    autosize
                    required
                    maxLength={500}
                    value={form.data.title}
                    aria-invalid={errors.title ? true : undefined}
                    onChange={(e) =>
                        form.setData(
                            'title',
                            e.target.value.replace(/\n+/g, ' '),
                        )
                    }
                />
                <InputError message={errors.title} />
            </div>
            <RichText
                id="e-description"
                label={t('audit.field.description')}
                rows={12}
                maxLength={50000}
                members={context.members}
                value={form.data.description}
                placeholder={t('tickets.description_placeholder')}
                error={errors.description}
                onChange={(value) => form.setData('description', value)}
                onMention={(id) =>
                    form.setData((data) => ({
                        ...data,
                        mentions: [...data.mentions, id],
                    }))
                }
            />
            <InputError message={errors.form} />
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => submit(true)}
            />
            <div className="form-actions">
                <Button
                    type="button"
                    variant="neutral"
                    onClick={() => setEditing(false)}
                >
                    {t('common.cancel')}
                </Button>
                <Button disabled={form.processing} data-test="save-ticket">
                    {form.processing && <Spinner />}
                    {t('common.save')}
                </Button>
            </div>
        </form>
    );
}

/** Cột phải: trạng thái, người phụ trách, priority, nhãn, hạn, Epic, module. Chọn là lưu ngay. */
function Side({
    project,
    ticket,
    context,
    parentOptions,
    fold,
}: Props & { parentOptions: EpicRef[]; fold: Fold }) {
    const t = useT();
    const locale = useLocale();
    const [errors, setErrors] = useState<Record<string, string>>({});
    const url = ticketUrl(project.code, ticket.number);
    const edit = ticket.can.edit;
    const me = usePage().props.auth.user.id;
    const save = (data: Record<string, string | number | number[] | null>) =>
        router.patch(url, data, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setErrors({}),
            onError: setErrors,
        });
    const status = useStatus();
    // không có quyền đóng thì không thấy cột nhóm Xong (trừ cột ticket đang đứng)
    const columns = useStatusList().filter(
        (s) =>
            s.category !== 'done' ||
            ticket.can.close ||
            s.key === ticket.status,
    );
    const toId = (value: string) => (value === '' ? null : Number(value));
    // ô nào đã có giá trị thì hiện, ô còn trống nằm trong "Thêm trường"
    const optional = [
        {
            show: ticket.type !== 'epic' && ticket.type !== 'subtask',
            set: !!ticket.parent,
            node: (
                <div className="field" key="epic">
                    <Label htmlFor="s-epic">{t('tickets.type.epic')}</Label>
                    <Combobox
                        id="s-epic"
                        searchable
                        value={String(ticket.parent?.id ?? '')}
                        options={[
                            {
                                value: '',
                                label: t('tickets.no_epic'),
                            },
                            ...parentOptions.map((e) => ({
                                value: String(e.id),
                                label: `${e.key} · ${e.title ?? ''}`,
                            })),
                        ]}
                        onChange={(id) => save({ parent_id: toId(id) })}
                    />
                    <InputError message={errors.parent_id} />
                </div>
            ),
        },
        {
            show: true,
            set: !!ticket.module,
            node: (
                <div className="field" key="module">
                    <Label htmlFor="s-module">{t('assets.module')}</Label>
                    <Combobox
                        id="s-module"
                        searchable
                        value={String(ticket.module?.id ?? '')}
                        options={[
                            { value: '', label: t('tickets.no_module') },
                            ...context.modules.map((m) => ({
                                value: String(m.id),
                                label: `${m.prefix} · ${m.name}`,
                            })),
                        ]}
                        onChange={(id) => save({ module_id: toId(id) })}
                    />
                </div>
            ),
        },
        {
            show: context.milestones.length > 0,
            set: !!ticket.milestone,
            node: (
                <div className="field" key="milestone">
                    <Label htmlFor="s-milestone">
                        {t('audit.field.milestone_id')}
                    </Label>
                    <Combobox
                        id="s-milestone"
                        searchable
                        value={String(ticket.milestone?.id ?? '')}
                        options={[
                            {
                                value: '',
                                label: t('tickets.no_milestone'),
                            },
                            // mốc đã xong chỉ còn khi ticket đang gắn vào nó
                            ...context.milestones
                                .filter(
                                    (m) =>
                                        !m.done ||
                                        m.id === ticket.milestone?.id,
                                )
                                .map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                })),
                        ]}
                        onChange={(id) => save({ milestone_id: toId(id) })}
                    />
                    {ticket.milestone && (
                        <Link
                            className="text-link justify-self-start"
                            href={`/projects/${project.code}/plans/${ticket.milestone.slug}`}
                            data-test="open-milestone"
                        >
                            {t('related.open_milestone')}
                        </Link>
                    )}
                </div>
            ),
        },
    ].filter((o) => o.show);

    return (
        <aside
            className="card fold grid content-start gap-5"
            aria-label={t('tickets.side')}
            data-test="side"
        >
            <FoldHead fold={fold} name={t('tickets.side')} title side="right" />
            <div className="field">
                <Label htmlFor="s-status">{t('audit.field.status')}</Label>
                {ticket.can_move ? (
                    <Combobox
                        id="s-status"
                        value={ticket.status}
                        options={columns.map(({ key }) => ({
                            value: key,
                            label: status(key).name,
                            icon: statusIcon(status(key)),
                        }))}
                        onChange={(status) => save({ status })}
                    />
                ) : (
                    <span>
                        <TicketStatusPill status={ticket.status} />
                    </span>
                )}
            </div>
            {edit ? (
                <>
                    <div className="field">
                        <Label htmlFor="s-assignee">
                            {t('audit.field.assignee_id')}
                        </Label>
                        <Combobox
                            id="s-assignee"
                            searchable
                            value={String(ticket.assignee?.id ?? '')}
                            placeholder={ticket.assignee?.name}
                            options={[
                                { value: '', label: t('tickets.unassigned') },
                                ...context.members.map((m) =>
                                    personOption(m, t),
                                ),
                            ]}
                            onChange={(id) => save({ assignee_id: toId(id) })}
                        />
                        {ticket.assignee?.id !== me &&
                            context.members.some((m) => m.id === me) && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="justify-self-start"
                                    data-test="assign-me"
                                    onClick={() => save({ assignee_id: me })}
                                >
                                    <UserRound />
                                    {t('tickets.assign_me')}
                                </Button>
                            )}
                        <InputError message={errors.assignee_id} />
                    </div>
                    <div className="field">
                        <Label htmlFor="s-priority">
                            {t('audit.field.priority')}
                        </Label>
                        <Combobox
                            id="s-priority"
                            value={ticket.priority ?? ''}
                            options={[
                                { value: '', label: t('tickets.no_priority') },
                                ...PRIORITIES.map((value) => ({
                                    value,
                                    label: t(`assets.level.${value}`),
                                    icon: levelIcon(value),
                                })),
                            ]}
                            onChange={(value) =>
                                save({ priority: value || null })
                            }
                        />
                    </div>
                    <div className="field">
                        <Label htmlFor="s-due">
                            {t('audit.field.due_date')}
                        </Label>
                        <DatePicker
                            id="s-due"
                            value={ticket.due_date ?? ''}
                            onChange={(value) =>
                                save({ due_date: value || null })
                            }
                        />
                    </div>
                    {ticket.type === 'subtask' && (
                        <div className="field">
                            <Label htmlFor="s-parent">
                                {t('audit.field.parent_id')}
                            </Label>
                            <CandidatePicker
                                project={project.code}
                                kind="parent"
                                placeholder={t('tickets.find_ticket')}
                                onPick={(item) => save({ parent_id: item.id })}
                                trigger={
                                    <Button
                                        id="s-parent"
                                        variant="outline"
                                        className="justify-start"
                                    >
                                        {ticket.parent?.key ??
                                            t('tickets.pick_parent')}
                                    </Button>
                                }
                            />
                            <InputError message={errors.parent_id} />
                        </div>
                    )}
                    {optional.filter((o) => o.set).map((o) => o.node)}
                    {optional.some((o) => !o.set) && (
                        <MoreFields
                            name="ticket-side"
                            remember
                            filled={false}
                            error={!!errors.parent_id}
                        >
                            {optional.filter((o) => !o.set).map((o) => o.node)}
                        </MoreFields>
                    )}
                </>
            ) : (
                <dl className="facts">
                    <Fact label={t('audit.field.assignee_id')} wide>
                        <PersonLabel person={ticket.assignee} />
                    </Fact>
                    <Fact label={t('audit.field.priority')}>
                        <LevelDot level={ticket.priority} />
                    </Fact>
                    <Fact label={t('audit.field.due_date')}>
                        {ticket.due_date ? <DueDate card={ticket} /> : '-'}
                    </Fact>
                    <Fact label={t('assets.module')} wide>
                        {ticket.module?.name ?? '-'}
                    </Fact>
                    {ticket.milestone && (
                        <Fact label={t('audit.field.milestone_id')} wide>
                            <Link
                                className="text-link"
                                href={`/projects/${project.code}/plans/${ticket.milestone.slug}`}
                            >
                                {ticket.milestone.name}
                            </Link>
                        </Fact>
                    )}
                </dl>
            )}
            <div className="grid gap-2">
                <span className="label">{t('tickets.labels')}</span>
                <div className="flex flex-wrap items-center gap-2">
                    {ticket.labels.map((l) => (
                        <LabelPill key={l.id} name={l.name} color={l.color} />
                    ))}
                    {ticket.labels.length === 0 &&
                        (!edit || context.labels.length === 0) && (
                            <span className="text-[var(--muted)]">
                                {t('tickets.no_labels')}
                            </span>
                        )}
                    {edit && context.labels.length > 0 && (
                        <MultiPicker
                            options={context.labels}
                            value={ticket.labels.map((l) => l.id)}
                            placeholder={t('tickets.find_label')}
                            render={(l) => (
                                <LabelPill name={l.name} color={l.color} />
                            )}
                            onChange={(labels) => save({ labels })}
                            trigger={
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    data-test="pick-labels"
                                >
                                    <Pencil />
                                    {t('tickets.pick_labels')}
                                </Button>
                            }
                        />
                    )}
                </div>
            </div>
            <dl className="facts border-t border-[var(--border)] pt-4">
                <Fact label={t('tickets.reporter')} wide>
                    <PersonLabel person={ticket.reporter} />
                </Fact>
                <Fact label={t('tickets.created_at')}>
                    {formatDateTime(ticket.created_at, locale)}
                </Fact>
                <Fact label={t('assets.updated_at')}>
                    {formatDateTime(ticket.updated_at, locale)}
                </Fact>
                {ticket.resolved_at && (
                    <Fact label={t('tickets.resolved_at')}>
                        {formatDateTime(ticket.resolved_at, locale)}
                    </Fact>
                )}
                <Fact
                    label={t('tickets.watchers', {
                        count: ticket.watchers.length,
                    })}
                    wide
                >
                    <span className="grid gap-2">
                        <span>{ticket.watchers.join(', ') || '-'}</span>
                        {ticket.can.watch && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="justify-self-start"
                                data-test="watch"
                                onClick={() =>
                                    router.post(
                                        `${url}/watch`,
                                        { watch: !ticket.watching },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {ticket.watching ? <BellOff /> : <Bell />}
                                {t(
                                    ticket.watching
                                        ? 'tickets.unwatch'
                                        : 'tickets.watch',
                                )}
                            </Button>
                        )}
                    </span>
                </Fact>
            </dl>
        </aside>
    );
}

/** Subtask của Story, Task, Bug; Story, Task, Bug của Epic */
function Children({ project, ticket, context }: Props) {
    const t = useT();
    const customTypes = useCustomTypes().map((c) => c.key);
    const types: TicketType[] =
        ticket.type === 'epic'
            ? ['story', 'task', 'bug', ...customTypes]
            : ['subtask'];
    const creatable = types.filter((type) => context.creatable.includes(type));
    // cột tự tạo trong nhóm Xong cũng là xong, như trên thẻ Kanban
    const status = useStatus();
    const done = ticket.children.filter(
        (c) => status(c.status).category === 'done',
    ).length;

    if (
        ticket.type === 'subtask' ||
        (ticket.children.length === 0 && creatable.length === 0)
    ) {
        return null;
    }

    return (
        <Block
            title={t(
                ticket.type === 'epic' ? 'tickets.in_epic' : 'tickets.subtasks',
                { done, count: ticket.children.length },
            )}
            action={
                <TicketDialog
                    project={project.code}
                    context={context}
                    parent={{ id: ticket.id, key: ticket.key }}
                    types={creatable}
                    trigger={
                        <Button
                            variant="outline"
                            size="sm"
                            data-test="add-child"
                        >
                            <Plus />
                            {t('tickets.add')}
                        </Button>
                    }
                />
            }
        >
            <ul className="grid gap-3">
                {ticket.children.map((child) => (
                    <li key={child.id}>
                        <TicketLine project={project.code} ticket={child}>
                            {child.assignee && (
                                <PersonLabel person={child.assignee} />
                            )}
                        </TicketLine>
                    </li>
                ))}
            </ul>
        </Block>
    );
}

function Links({
    project,
    ticket,
    links,
}: Omit<Props, 'context'> & { links: TicketLink[] }) {
    const t = useT();
    const [type, setType] = useState<string>('relates');
    const [error, setError] = useState<string>();
    const url = `${ticketUrl(project.code, ticket.number)}/links`;

    if (links.length === 0 && !ticket.can.edit) {
        return null;
    }

    return (
        <Block
            title={t('tickets.links')}
            action={
                ticket.can.edit && (
                    <span className="flex flex-wrap gap-2">
                        <span className="w-48">
                            <label htmlFor="link-type" className="sr-only">
                                {t('tickets.link_type')}
                            </label>
                            <Combobox
                                id="link-type"
                                className="select-sm"
                                value={type}
                                options={LINK_TYPES.map((value) => ({
                                    value,
                                    label: t(`tickets.link.${value}`),
                                }))}
                                onChange={setType}
                            />
                        </span>
                        <CandidatePicker
                            project={project.code}
                            kind="ticket"
                            placeholder={t('tickets.find_ticket')}
                            exclude={[ticket.id]}
                            onPick={(item) =>
                                router.post(
                                    url,
                                    { type, target: item.id },
                                    {
                                        preserveScroll: true,
                                        onStart: () => setError(undefined),
                                        onError: (e) => setError(e.target),
                                    },
                                )
                            }
                            trigger={
                                <Button
                                    variant="outline"
                                    size="sm"
                                    data-test="add-link"
                                >
                                    <Link2 />
                                    {t('tickets.link_add')}
                                </Button>
                            }
                        />
                    </span>
                )
            }
        >
            <InputError message={error} />
            <ul className="grid gap-3">
                {links.map((link) => (
                    <li key={link.id} className="flex items-center gap-2">
                        <span className="min-w-0 flex-1">
                            <TicketLine
                                project={project.code}
                                ticket={{ ...link, type: link.ticket_type }}
                            >
                                <span className="text-[var(--muted)]">
                                    {t(`tickets.link.${link.type}`)}
                                </span>
                            </TicketLine>
                        </span>
                        {ticket.can.edit && (
                            <Button
                                variant="ghost-danger"
                                size="icon-sm"
                                aria-label={t('tickets.link_remove', {
                                    key: link.key,
                                })}
                                onClick={() =>
                                    router.delete(`${url}/${link.id}`, {
                                        preserveScroll: true,
                                    })
                                }
                            >
                                <X />
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
        </Block>
    );
}

/** Requirement, test case và độ phủ của Story; ticket khác chỉ có test case gắn thẳng */
function TestingBlock({
    project,
    ticket,
    testing,
}: Omit<Props, 'context'> & { testing: Testing }) {
    const t = useT();

    if (testing === null) {
        return null;
    }

    const { requirements, test_cases: cases, results } = testing;
    const withUntested = (r: Omit<RunStats, 'untested'>): RunStats => ({
        ...r,
        untested: r.total - r.pass - r.fail - r.blocked - r.skipped,
    });
    const covered = requirements?.filter((r) => r.test_cases > 0).length ?? 0;
    const attach = (id: number, on: boolean) =>
        router.post(
            `${ticketUrl(project.code, ticket.number)}/test-cases`,
            { test_case: id, attach: on },
            { preserveScroll: true },
        );
    const setStory = (key: string, story: number | null) =>
        router.patch(
            `/projects/${project.code}/requirements/${key}/story`,
            { story_id: story },
            { preserveScroll: true },
        );

    return (
        <>
            {results && (
                <Block title={t('runs.latest_results')}>
                    <ResultBar stats={withUntested(results)} />
                    <OutcomeLegend stats={withUntested(results)} />
                </Block>
            )}
            {requirements &&
                (requirements.length > 0 || ticket.can.link_requirement) && (
                    <Block
                        title={
                            requirements.length > 0
                                ? t('tickets.requirements_covered', {
                                      covered,
                                      total: requirements.length,
                                  })
                                : 'Requirement'
                        }
                        action={
                            ticket.can.link_requirement && (
                                <CandidatePicker
                                    project={project.code}
                                    kind="requirement"
                                    placeholder={t(
                                        'assets.search_requirements',
                                    )}
                                    exclude={requirements.map((r) => r.id)}
                                    onPick={(r) => setStory(r.key, ticket.id)}
                                    trigger={
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            data-test="add-requirement"
                                        >
                                            <Plus />
                                            {t('tickets.attach_requirement')}
                                        </Button>
                                    }
                                />
                            )
                        }
                    >
                        <ul className="grid gap-4" data-test="requirements">
                            {requirements.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex items-start gap-2"
                                >
                                    <span className="grid min-w-0 flex-1 gap-1">
                                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <Link
                                                className="text-link font-mono"
                                                href={assetUrl(
                                                    project.code,
                                                    'requirements',
                                                    { open: r.key },
                                                )}
                                            >
                                                {r.key}
                                            </Link>
                                            <RequirementStatusPill
                                                status={r.status}
                                            />
                                            {r.test_cases > 0 ? (
                                                <Link
                                                    className="text-link"
                                                    href={assetUrl(
                                                        project.code,
                                                        'test-cases',
                                                        {
                                                            req_id: r.key,
                                                            state: 'active',
                                                        },
                                                    )}
                                                >
                                                    {t('tickets.case_count', {
                                                        count: r.test_cases,
                                                    })}
                                                </Link>
                                            ) : (
                                                <span className="pill pill-no-dot pill-amber">
                                                    <TriangleAlert
                                                        className="size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                    {t('assets.not_covered')}
                                                </span>
                                            )}
                                        </span>
                                        <Markdown inline text={r.title} />
                                        {r.test_cases > 0 && (
                                            <OutcomeLegend
                                                stats={withUntested(r.results)}
                                                href={(result) =>
                                                    assetUrl(
                                                        project.code,
                                                        'test-cases',
                                                        {
                                                            req_id: r.key,
                                                            state: 'active',
                                                            result,
                                                        },
                                                    )
                                                }
                                            />
                                        )}
                                    </span>
                                    {ticket.can.link_requirement && (
                                        <Button
                                            variant="ghost-danger"
                                            size="icon-sm"
                                            aria-label={t('tickets.detach', {
                                                key: r.key,
                                            })}
                                            onClick={() =>
                                                setStory(r.key, null)
                                            }
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Block>
                )}
            {cases && (cases.length > 0 || ticket.can.link_test_case) && (
                <Block
                    title={t(
                        ticket.type === 'story'
                            ? 'tickets.direct_cases'
                            : 'assets.linked_test_cases',
                        { count: cases.length },
                    )}
                    action={
                        ticket.can.link_test_case && (
                            <CandidatePicker
                                project={project.code}
                                kind="test_case"
                                placeholder={t('assets.search_test_cases')}
                                exclude={cases.map((c) => c.id)}
                                onPick={(c) => attach(c.id, true)}
                                trigger={
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        data-test="add-case"
                                    >
                                        <Plus />
                                        {t('tickets.attach_case')}
                                    </Button>
                                }
                            />
                        )
                    }
                >
                    <ul className="grid gap-4">
                        {cases.map((c) => (
                            <li key={c.id} className="flex items-start gap-2">
                                <span className="grid min-w-0 flex-1 gap-1">
                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <Link
                                            className="text-link font-mono"
                                            href={assetUrl(
                                                project.code,
                                                'test-cases',
                                                { open: c.key },
                                            )}
                                        >
                                            {c.key}
                                        </Link>
                                        <OutcomeBadge result={c.last} />
                                        <LevelDot level={c.priority} />
                                        <PlatformLabel platform={c.platform} />
                                        {c.deprecated && <DeprecatedPill />}
                                    </span>
                                    <Markdown inline text={c.title} />
                                </span>
                                {ticket.can.link_test_case && (
                                    <Button
                                        variant="ghost-danger"
                                        size="icon-sm"
                                        aria-label={t('tickets.detach', {
                                            key: c.key,
                                        })}
                                        onClick={() => attach(c.id, false)}
                                    >
                                        <X />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Block>
            )}
        </>
    );
}

export default function TicketShow({
    project,
    can,
    ticket,
    links,
    comments,
    testing,
    bug,
    parentOptions,
    issues,
    trackers,
    related,
    ...context
}: TicketContext & {
    related: RelatedGroup[];
    project: ProjectSummary;
    can: ProjectAbilities;
    ticket: TicketDetail;
    links: TicketLink[];
    comments: TicketCommentList;
    testing: Testing;
    bug: BugInfo | null;
    parentOptions: EpicRef[];
    issues: ExternalIssue[];
    trackers: TrackerRef[];
}) {
    const t = useT();
    const [tab, setTab] = useState<'comments' | 'history'>('comments');
    const fold = useFold('ticket-side');
    const { preferences } = usePreferences();
    const [deleting, setDeleting] = useState(false);
    const subtasks = ticket.type === 'epic' ? 0 : ticket.children.length;

    return (
        <>
            <Head title={`${ticket.key} ${ticket.title ?? ''}`} />
            <ProjectLayout
                project={project}
                can={can}
                back={ticketStart(project.code, preferences.ticket_view)}
            >
                <div className={cn('ticket', fold.folded && 'is-folded')}>
                    <article className="grid content-start gap-5">
                        <div className="card grid gap-6">
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                <TypePill type={ticket.type} />
                                <CopyKey value={ticket.key} />
                                {ticket.external_code && (
                                    <span className="min-w-0 font-mono [overflow-wrap:anywhere] text-[var(--muted)]">
                                        {ticket.external_code}
                                    </span>
                                )}
                                {(ticket.source === 'ai' ||
                                    ticket.source === 'api') && (
                                    <span className="pill pill-no-dot pill-indigo">
                                        <Bot
                                            className="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {t('tickets.by_agent', {
                                            agent: ticket.agent ?? 'AI',
                                        })}
                                    </span>
                                )}
                                <span className="ml-auto flex flex-wrap gap-1">
                                    {ticket.can.delete && (
                                        <Button
                                            variant="ghost-danger"
                                            size="sm"
                                            data-test="delete-ticket"
                                            onClick={() => setDeleting(true)}
                                        >
                                            <Trash2 />
                                            {t('common.delete')}
                                        </Button>
                                    )}
                                </span>
                            </div>
                            {ticket.parent && (
                                <TicketLine
                                    project={project.code}
                                    ticket={ticket.parent}
                                />
                            )}
                            <Content
                                project={project}
                                ticket={ticket}
                                context={context}
                            />
                            {bug && (
                                <BugBlock
                                    project={project.code}
                                    ticket={ticket}
                                    bug={bug}
                                    canRunJobs={can.runJobs}
                                />
                            )}
                            <Related groups={related} />
                            <Children
                                project={project}
                                ticket={ticket}
                                context={context}
                            />
                            <TestingBlock
                                project={project}
                                ticket={ticket}
                                testing={testing}
                            />
                            <Links
                                project={project}
                                ticket={ticket}
                                links={links}
                            />
                            <ExternalIssues
                                url={`${ticketUrl(project.code, ticket.number)}/issues`}
                                issues={issues}
                                trackers={trackers}
                                canEdit={ticket.can.edit}
                            />
                            <TicketAttachments
                                project={project.code}
                                number={ticket.number}
                                items={ticket.attachments}
                                canUpload={ticket.can.comment}
                            />
                        </div>
                        <section
                            id="comments"
                            className="card grid scroll-mt-24 gap-5"
                            aria-label={t('tickets.activity')}
                        >
                            <div
                                className="tabs"
                                role="tablist"
                                aria-label={t('tickets.activity')}
                            >
                                {(
                                    [
                                        [
                                            'comments',
                                            t('tickets.comments_count', {
                                                count: comments.total,
                                            }),
                                        ],
                                        ['history', t('audit.history')],
                                    ] as const
                                ).map(([key, label]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        role="tab"
                                        id={`tab-${key}`}
                                        className="tab"
                                        aria-selected={tab === key}
                                        aria-controls="activity-panel"
                                        onClick={() => setTab(key)}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                            <div
                                id="activity-panel"
                                role="tabpanel"
                                aria-labelledby={`tab-${tab}`}
                            >
                                {/* chỉ ẩn, không gỡ: comment đang viết dở vẫn còn khi quay lại */}
                                <div hidden={tab !== 'comments'}>
                                    <TicketComments
                                        project={project.code}
                                        number={ticket.number}
                                        comments={comments}
                                        members={context.members}
                                        canComment={ticket.can.comment}
                                    />
                                </div>
                                {tab === 'history' && (
                                    <HistoryList
                                        projectCode={project.code}
                                        type="work_item"
                                        id={ticket.id}
                                    />
                                )}
                            </div>
                        </section>
                    </article>
                    <Side
                        fold={fold}
                        project={project}
                        ticket={ticket}
                        context={context}
                        parentOptions={parentOptions}
                    />
                </div>
                {deleting && (
                    <ConfirmDialog
                        title={t('tickets.delete_title', { key: ticket.key })}
                        description={
                            subtasks > 0
                                ? t('tickets.delete_with_subtasks', {
                                      count: subtasks,
                                  })
                                : t('tickets.delete_help')
                        }
                        confirm={t('common.delete')}
                        onClose={() => setDeleting(false)}
                        onConfirm={() =>
                            router.delete(
                                ticketUrl(project.code, ticket.number),
                                { onFinish: () => setDeleting(false) },
                            )
                        }
                    />
                )}
            </ProjectLayout>
        </>
    );
}

TicketShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
