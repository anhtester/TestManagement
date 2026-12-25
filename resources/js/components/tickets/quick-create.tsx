import { useForm, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronDown,
    CornerDownLeft,
    Flag,
    Plus,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { PriorityIcon } from '@/components/asset-pills';
import InputError from '@/components/input-error';
import {
    PersonAvatar,
    TypeIcon,
    useTicketType,
    useTypeOptions,
} from '@/components/tickets/pills';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { cn } from '@/lib/utils';
import { PRIORITIES } from '@/types/ticket';
import type { TicketContext, TicketStatus, TicketType } from '@/types/ticket';

type Draft = {
    type: TicketType;
    title: string;
    priority: string;
    assignee_id: number | null;
    due_date: string;
};

/** Phần trở về trống sau mỗi ticket; loại thì giữ để gõ tiếp */
const EMPTY = { title: '', priority: '', assignee_id: null, due_date: '' };

/** Giá trị của mục "Chưa giao", "Chưa đặt" */
const NONE = '';

type Props = {
    project: string;
    /** id của ô, duy nhất trên trang */
    id: string;
    types: TicketType[];
    /** loại chọn sẵn; bỏ trống là Task */
    type?: TicketType;
    parentId?: number | null;
    /** cột Kanban chứa ticket mới */
    status?: TicketStatus;
};

/**
 * Tạo nhanh như Jira (người dùng yêu cầu 25-12-2026): ô tiêu đề nhiều dòng, dưới là loại, Priority, hạn, người phụ trách
 * chọn bằng icon. Enter để tạo, ở lại ô để gõ tiếp ticket sau. Có onCancel: ô trong cột Kanban, Esc, nút X hoặc bấm ra
 * ngoài lúc chưa gõ gì thì đóng; không có thì nằm gọn trên một hàng.
 */
export default function QuickCreate({
    project,
    id,
    types,
    type,
    parentId = null,
    status,
    onCancel,
}: Props & { onCancel?: () => void }) {
    const t = useT();
    const locale = useLocale();
    const typeOptions = useTypeOptions();
    const typeView = useTicketType();
    const { members = [], bugPriority = null } = usePage()
        .props as Partial<TicketContext>;
    const box = useRef<HTMLFormElement>(null);
    const form = useForm<Draft>({
        type:
            type && types.includes(type)
                ? type
                : types.includes('task')
                  ? 'task'
                  : types[0],
        ...EMPTY,
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    // bug chưa chọn người nhận, priority thì không gửi, để server điền mặc định của dự án
    const [picked, setPicked] = useState({ assignee: false, priority: false });
    const isBug = data.type === 'bug';
    const priority = (
        isBug && !picked.priority ? (bugPriority ?? '') : data.priority
    ) as (typeof PRIORITIES)[number] | '';
    const assignee = members.find((m) => m.id === data.assignee_id) ?? null;
    const blank = data.title.trim() === '';
    const inColumn = onCancel !== undefined;

    const focusTitle = () => box.current?.querySelector('textarea')?.focus();

    useEffect(() => {
        if (inColumn) {
            box.current?.querySelector('textarea')?.focus();
            box.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [inColumn]);

    // bấm ra ngoài lúc chưa gõ gì thì đóng; đang mở danh sách, lịch thì lần bấm đó chỉ đóng danh sách
    useEffect(() => {
        if (!onCancel || !blank) {
            return;
        }

        const outside = (e: PointerEvent) => {
            if (
                !box.current?.contains(e.target as Node) &&
                !document.querySelector('[data-radix-popper-content-wrapper]')
            ) {
                onCancel();
            }
        };

        document.addEventListener('pointerdown', outside, true);

        return () => document.removeEventListener('pointerdown', outside, true);
    }, [onCancel, blank]);

    const create = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            priority:
                isBug && !picked.priority ? undefined : draft.priority || null,
            assignee_id:
                isBug && !picked.assignee ? undefined : draft.assignee_id,
            due_date: draft.due_date || null,
            parent_id: parentId,
            stay: true,
            ...(status ? { status } : {}),
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(`/projects/${project}/tickets`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setData((draft) => ({ ...draft, ...EMPTY }));
                setPicked({ assignee: false, priority: false });
                focusTitle();
            },
        });
    };

    return (
        <form
            ref={box}
            noValidate
            className="grid gap-2"
            onSubmit={(e) => {
                e.preventDefault();

                if (!form.processing && !blank) {
                    create();
                }
            }}
            onKeyDown={(e) => {
                // Esc trong danh sách, lịch chỉ đóng danh sách đó
                if (
                    e.key === 'Escape' &&
                    onCancel &&
                    !e.defaultPrevented &&
                    box.current?.contains(e.target as Node)
                ) {
                    onCancel();
                }
            }}
        >
            <div
                className={cn('quick', !inColumn && 'quick--row')}
                data-tour="ticket-quick"
            >
                <Textarea
                    autosize
                    rows={inColumn ? 3 : 1}
                    className="quick__title"
                    aria-label={t('tickets.quick_title')}
                    placeholder={t('tickets.quick_title')}
                    maxLength={500}
                    required
                    value={data.title}
                    aria-invalid={errors.title ? true : undefined}
                    data-test={id}
                    onChange={(e) =>
                        // tiêu đề là một dòng: dán nhiều dòng thì nối lại
                        setData(
                            'title',
                            e.target.value.replace(/\s*\n\s*/g, ' '),
                        )
                    }
                    onKeyDown={(e) => {
                        if (e.key === 'Enter' && !e.nativeEvent.isComposing) {
                            e.preventDefault();
                            e.currentTarget.form?.requestSubmit();
                        }
                    }}
                />
                {onCancel && (
                    <button
                        type="button"
                        className="quick__btn quick__close"
                        aria-label={t('common.cancel')}
                        data-tip={t('common.cancel')}
                        data-test={`${id}-cancel`}
                        onClick={onCancel}
                    >
                        <X aria-hidden="true" />
                    </button>
                )}
                <div className="quick__bar">
                    <Combobox
                        id={`${id}-type`}
                        className="quick__btn"
                        label={`${t('audit.field.type')}: ${typeView(data.type).name}`}
                        value={data.type}
                        options={typeOptions(types)}
                        trigger={
                            <>
                                <TypeIcon type={data.type} />
                                <ChevronDown aria-hidden="true" />
                            </>
                        }
                        onChange={(value) =>
                            setData('type', value as TicketType)
                        }
                    />
                    <Combobox
                        id={`${id}-priority`}
                        className="quick__btn"
                        label={`${t('audit.field.priority')}: ${t(priority ? `assets.level.${priority}` : 'tickets.no_priority')}`}
                        value={priority}
                        options={[
                            { value: NONE, label: t('tickets.no_priority') },
                            ...PRIORITIES.map((value) => ({
                                value,
                                label: t(`assets.level.${value}`),
                                icon: <PriorityIcon level={value} />,
                            })),
                        ]}
                        trigger={
                            priority ? (
                                <PriorityIcon level={priority} />
                            ) : (
                                <Flag aria-hidden="true" />
                            )
                        }
                        onChange={(value) => {
                            setPicked({ ...picked, priority: true });
                            setData('priority', value);
                        }}
                    />
                    <DatePicker
                        id={`${id}-due`}
                        className="quick__btn"
                        label={`${t('audit.field.due_date')}: ${data.due_date ? formatDate(data.due_date, locale) : t('tickets.no_priority')}`}
                        value={data.due_date}
                        trigger={
                            <>
                                <CalendarDays aria-hidden="true" />
                                {data.due_date &&
                                    formatDate(data.due_date, locale)}
                            </>
                        }
                        onChange={(value) => setData('due_date', value)}
                    />
                    <Combobox
                        id={`${id}-assignee`}
                        searchable
                        className="quick__btn"
                        label={`${t('audit.field.assignee_id')}: ${assignee?.name ?? t('tickets.unassigned')}`}
                        value={String(data.assignee_id ?? NONE)}
                        options={[
                            { value: NONE, label: t('tickets.unassigned') },
                            ...members.map((m) => personOption(m, t)),
                        ]}
                        trigger={<PersonAvatar person={assignee} />}
                        onChange={(value) => {
                            setPicked({ ...picked, assignee: true });
                            setData(
                                'assignee_id',
                                value === NONE ? null : Number(value),
                            );
                        }}
                    />
                    <Button
                        variant="soft"
                        size="icon-sm"
                        className="quick__send"
                        disabled={form.processing || blank}
                        aria-label={t('tickets.create')}
                        data-tip={`${t('tickets.create')} (Enter)`}
                        data-test={`${id}-save`}
                    >
                        {form.processing ? <Spinner /> : <CornerDownLeft />}
                    </Button>
                </div>
            </div>
            <InputError
                message={
                    errors.title ??
                    errors.type ??
                    errors.status ??
                    errors.parent_id ??
                    errors.priority ??
                    errors.due_date ??
                    errors.assignee_id
                }
            />
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => create(true)}
            />
        </form>
    );
}

/** Nút "Thêm ticket" ở đáy cột Kanban, bấm mới mở ô tạo nhanh */
export function ColumnCreate(props: Props) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return open ? (
        <QuickCreate {...props} onCancel={() => setOpen(false)} />
    ) : (
        <Button
            type="button"
            variant="ghost"
            className="w-full"
            data-test={`${props.id}-open`}
            data-tour="ticket-quick"
            onClick={() => setOpen(true)}
        >
            <Plus />
            {t('tickets.quick_open')}
        </Button>
    );
}
