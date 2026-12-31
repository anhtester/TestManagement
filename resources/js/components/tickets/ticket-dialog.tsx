import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { levelIcon } from '@/components/asset-pills';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import { CandidatePicker, MultiPicker } from '@/components/tickets/picker';
import { LabelPill, useTypeOptions } from '@/components/tickets/pills';
import MoreFields from '@/components/more-fields';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { PRIORITIES } from '@/types/ticket';
import type { TicketContext, TicketType } from '@/types/ticket';

type Draft = {
    type: TicketType;
    title: string;
    description: string;
    priority: string;
    parent_id: number | null;
    module_id: number | null;
    milestone_id: number | null;
    assignee_id: number | null;
    due_date: string;
    labels: number[];
    mentions: number[];
};

type ParentRef = { id: number; key: string };

const toId = (value: string) => (value === '' ? null : Number(value));

function TicketForm({
    project,
    context,
    types,
    parent,
    onDone,
}: {
    project: string;
    context: TicketContext;
    types: TicketType[];
    parent?: ParentRef;
    onDone: () => void;
}) {
    const t = useT();
    const typeOptions = useTypeOptions();
    const form = useForm<Draft>({
        // đang lọc User Story mà bấm Tạo thì chọn sẵn User Story, như ô thêm nhanh dưới danh sách
        type:
            types.find((type) => type === context.filters.type) ??
            (types.includes('task') ? 'task' : types[0]),
        title: '',
        description: '',
        priority: '',
        parent_id: parent?.id ?? null,
        module_id: null,
        milestone_id: null,
        assignee_id: null,
        due_date: '',
        labels: [],
        mentions: [],
    });
    const [parentKey, setParentKey] = useState('');
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    // bug chưa chọn người nhận, priority thì hiện sẵn mặc định của dự án; không gửi để server tự điền (cả theo module của ticket cha)
    const [picked, setPicked] = useState({ assignee: false, priority: false });
    const isBug = data.type === 'bug';
    const autoAssignee = isBug && !picked.assignee;
    const autoPriority = isBug && !picked.priority;
    const assignee = autoAssignee
        ? (context.modules.find((m) => m.id === data.module_id)
              ?.bug_assignee_id ?? null)
        : data.assignee_id;
    const priority = autoPriority ? (context.bugPriority ?? '') : data.priority;

    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            description: draft.description || null,
            priority: autoPriority ? undefined : draft.priority || null,
            assignee_id: autoAssignee ? undefined : draft.assignee_id,
            due_date: draft.due_date || null,
            stay: true,
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(`/projects/${project}/tickets`, {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="form-split">
                <div className="grid content-start gap-5">
                    <div className="field">
                        <Label htmlFor="t-title">
                            {t('audit.field.title')}
                        </Label>
                        <Textarea
                            id="t-title"
                            rows={1}
                            autosize
                            required
                            maxLength={500}
                            value={data.title}
                            aria-invalid={errors.title ? true : undefined}
                            onChange={(e) =>
                                // tiêu đề là một dòng: dán nhiều dòng thì nối lại
                                setData(
                                    'title',
                                    e.target.value.replace(/\n+/g, ' '),
                                )
                            }
                            onKeyDown={(e) => {
                                if (
                                    e.key === 'Enter' &&
                                    !e.nativeEvent.isComposing
                                ) {
                                    e.preventDefault();
                                    e.currentTarget.form?.requestSubmit();
                                }
                            }}
                        />
                        <InputError message={errors.title} />
                    </div>
                    <RichText
                        id="t-description"
                        label={t('audit.field.description')}
                        rows={12}
                        maxLength={50000}
                        members={context.members}
                        value={data.description}
                        placeholder={t('tickets.description_placeholder')}
                        error={errors.description}
                        onChange={(value) => setData('description', value)}
                        onMention={(id) =>
                            setData((draft) => ({
                                ...draft,
                                mentions: [...draft.mentions, id],
                            }))
                        }
                    />
                </div>
                <div className="form-split__side">
                    <div className="field">
                        <Label htmlFor="t-type">{t('audit.field.type')}</Label>
                        <Combobox
                            id="t-type"
                            value={data.type}
                            options={typeOptions(types)}
                            onChange={(type) => {
                                setData({
                                    ...data,
                                    type: type as TicketType,
                                    parent_id: parent?.id ?? null,
                                });
                                setParentKey('');
                            }}
                        />
                    </div>
                    {!parent && data.type === 'subtask' && (
                        <div className="field">
                            <Label htmlFor="t-parent">
                                {t('audit.field.parent_id')}
                            </Label>
                            <CandidatePicker
                                project={project}
                                kind="parent"
                                placeholder={t('tickets.find_ticket')}
                                onPick={(item) => {
                                    setData('parent_id', item.id);
                                    setParentKey(item.key);
                                }}
                                trigger={
                                    <Button
                                        id="t-parent"
                                        type="button"
                                        variant="outline"
                                        className="justify-start"
                                    >
                                        {parentKey || t('tickets.pick_parent')}
                                    </Button>
                                }
                            />
                            <InputError message={errors.parent_id} />
                        </div>
                    )}
                    <div className="field">
                        <Label htmlFor="t-assignee">
                            {t('audit.field.assignee_id')}
                        </Label>
                        <Combobox
                            id="t-assignee"
                            searchable
                            value={String(assignee ?? '')}
                            options={[
                                { value: '', label: t('tickets.unassigned') },
                                ...context.members.map((m) =>
                                    personOption(m, t),
                                ),
                            ]}
                            onChange={(id) => {
                                setPicked({ ...picked, assignee: true });
                                setData('assignee_id', toId(id));
                            }}
                        />
                        <InputError message={errors.assignee_id} />
                    </div>
                    <div className="field">
                        <Label htmlFor="t-priority">
                            {t('audit.field.priority')}
                        </Label>
                        <Combobox
                            id="t-priority"
                            value={priority}
                            options={[
                                { value: '', label: t('tickets.no_priority') },
                                ...PRIORITIES.map((value) => ({
                                    value,
                                    label: t(`assets.level.${value}`),
                                    icon: levelIcon(value),
                                })),
                            ]}
                            onChange={(value) => {
                                setPicked({ ...picked, priority: true });
                                setData('priority', value);
                            }}
                        />
                    </div>
                    <div className="field">
                        <Label htmlFor="t-due">
                            {t('audit.field.due_date')}
                        </Label>
                        <DatePicker
                            id="t-due"
                            value={data.due_date}
                            onChange={(value) => setData('due_date', value)}
                        />
                    </div>
                    <MoreFields
                        name="ticket"
                        remember
                        filled={false}
                        error={!!errors.parent_id && data.type !== 'subtask'}
                    >
                        {!parent &&
                            data.type !== 'subtask' &&
                            data.type !== 'epic' && (
                                <div className="field">
                                    <Label htmlFor="t-epic">
                                        {t('tickets.type.epic')}
                                    </Label>
                                    <Combobox
                                        id="t-epic"
                                        searchable
                                        value={String(data.parent_id ?? '')}
                                        options={[
                                            {
                                                value: '',
                                                label: t('tickets.no_epic'),
                                            },
                                            ...context.epics.map((e) => ({
                                                value: String(e.id),
                                                label: `${e.key} · ${e.title ?? ''}`,
                                            })),
                                        ]}
                                        onChange={(id) =>
                                            setData('parent_id', toId(id))
                                        }
                                    />
                                    <InputError message={errors.parent_id} />
                                </div>
                            )}
                        <div className="field">
                            <Label htmlFor="t-module">
                                {t('assets.module')}
                            </Label>
                            <Combobox
                                id="t-module"
                                searchable
                                value={String(data.module_id ?? '')}
                                options={[
                                    {
                                        value: '',
                                        label: t('tickets.no_module'),
                                    },
                                    ...context.modules.map((m) => ({
                                        value: String(m.id),
                                        label: `${m.prefix} · ${m.name}`,
                                    })),
                                ]}
                                onChange={(id) =>
                                    setData('module_id', toId(id))
                                }
                            />
                        </div>
                        {context.milestones.length > 0 && (
                            <div className="field">
                                <Label htmlFor="t-milestone">
                                    {t('audit.field.milestone_id')}
                                </Label>
                                <Combobox
                                    id="t-milestone"
                                    searchable
                                    value={String(data.milestone_id ?? '')}
                                    options={[
                                        {
                                            value: '',
                                            label: t('tickets.no_milestone'),
                                        },
                                        ...context.milestones
                                            .filter((m) => !m.done)
                                            .map((m) => ({
                                                value: String(m.id),
                                                label: m.name,
                                            })),
                                    ]}
                                    onChange={(id) =>
                                        setData('milestone_id', toId(id))
                                    }
                                />
                            </div>
                        )}
                        {context.labels.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2">
                                {context.labels
                                    .filter((l) => data.labels.includes(l.id))
                                    .map((l) => (
                                        <LabelPill
                                            key={l.id}
                                            name={l.name}
                                            color={l.color}
                                        />
                                    ))}
                                <MultiPicker
                                    options={context.labels}
                                    value={data.labels}
                                    placeholder={t('tickets.find_label')}
                                    render={(l) => (
                                        <LabelPill
                                            name={l.name}
                                            color={l.color}
                                        />
                                    )}
                                    onChange={(ids) => setData('labels', ids)}
                                    trigger={
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Plus />
                                            {t('tickets.labels')}
                                        </Button>
                                    }
                                />
                            </div>
                        )}
                    </MoreFields>
                </div>
            </div>
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => submit(true)}
            />
            <DialogFooter className="dialog-foot gap-2">
                <Button type="button" variant="neutral" onClick={onDone}>
                    {t('common.cancel')}
                </Button>
                <Button disabled={form.processing} data-test="save-ticket">
                    {form.processing && <Spinner />}
                    {t('tickets.create')}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Hộp tạo ticket. parent: tạo ticket con ngay trong ticket đang mở. */
export default function TicketDialog({
    project,
    context,
    parent,
    types = context.creatable,
    trigger,
}: {
    project: string;
    context: TicketContext;
    parent?: ParentRef;
    types?: TicketType[];
    trigger: React.ReactNode;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);

    if (types.length === 0) {
        return null;
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent
                className="max-h-[92svh] overflow-y-auto sm:max-w-6xl"
                // đang viết dài mà lỡ bấm ra ngoài thì không mất
                onInteractOutside={(e) => e.preventDefault()}
                // vào thẳng ô tiêu đề, không dừng ở ô loại
                onOpenAutoFocus={(e) => {
                    e.preventDefault();
                    document.getElementById('t-title')?.focus();
                }}
            >
                <DialogTitle>
                    {parent
                        ? t('tickets.create_in', { key: parent.key })
                        : t('tickets.create')}
                </DialogTitle>
                <DialogDescription>
                    {t('tickets.create_help')}
                </DialogDescription>
                <TicketForm
                    project={project}
                    context={context}
                    types={types}
                    parent={parent}
                    onDone={() => setOpen(false)}
                />
            </DialogContent>
        </Dialog>
    );
}
