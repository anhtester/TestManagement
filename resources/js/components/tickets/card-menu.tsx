import { router, usePage } from '@inertiajs/react';
import {
    ArrowDownToLine,
    ArrowUpToLine,
    CircleDot,
    Copy,
    Ellipsis,
    Eye,
    EyeOff,
    Link2,
    Pencil,
    Shapes,
    SignalHigh,
    Tags,
    Trash2,
    UserRound,
    Zap,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode, SyntheticEvent } from 'react';
import { toast } from 'sonner';
import { PriorityIcon } from '@/components/asset-pills';
import ConfirmDialog from '@/components/confirm-dialog';
import {
    LabelPill,
    PersonAvatar,
    statusIcon,
    useStatus,
    useTypeOptions,
} from '@/components/tickets/pills';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { cn } from '@/lib/utils';
import { PRIORITIES } from '@/types/ticket';
import type { Card, TicketContext } from '@/types/ticket';

/** Lựa chọn "để trống" trong menu và ô chọn */
const NONE = '__none';

const base = (project: string, card: Pick<Card, 'number'>) =>
    `/projects/${project}/ticket/${project}-${card.number}`;

/** Lỗi khi sửa ngay trên thẻ không có ô nhập để gắn vào: báo bằng toast */
const showErrors = (errors: Record<string, string>) =>
    toast.error(Object.values(errors)[0]);

/** Sửa một trường của ticket ngay tại danh sách, giữ nguyên chỗ đang xem */
function patch(
    project: string,
    card: Card,
    data: Record<string, string | number | number[] | null>,
    done?: () => void,
) {
    router.patch(base(project, card), data, {
        preserveScroll: true,
        preserveState: true,
        onError: showErrors,
        onFinish: done,
    });
}

/** Menu, hộp thoại vẽ ở ngoài thẻ nhưng sự kiện React vẫn nổi lên thẻ: chặn để không kéo thẻ, không mở ticket */
const stop = (e: SyntheticEvent) => e.stopPropagation();
const shield = {
    onMouseDown: stop,
    onTouchStart: stop,
    onClick: stop,
    onKeyDown: stop,
};

/** Sửa tên ngay tại chỗ: Enter hoặc bấm ra ngoài để lưu, Esc để bỏ */
export function RenameField({
    project,
    card,
    onDone,
}: {
    project: string;
    card: Card;
    onDone: () => void;
}) {
    const t = useT();
    const [title, setTitle] = useState(card.title ?? '');
    const field = useRef<HTMLSpanElement>(null);
    const finished = useRef(false);

    // menu vừa đóng còn trả focus về nút của nó, nên đợi xong mới đặt con trỏ vào ô
    useEffect(() => {
        const timer = setTimeout(() => {
            const input = field.current?.querySelector('textarea');
            input?.focus();
            input?.select();
        }, 30);

        return () => clearTimeout(timer);
    }, []);

    const finish = (save: boolean) => {
        if (finished.current) {
            return;
        }

        finished.current = true;
        const next = title.trim();

        if (save && next !== '' && next !== card.title) {
            patch(project, card, { title: next }, onDone);
        } else {
            onDone();
        }
    };

    return (
        <span ref={field} className="block w-full min-w-0" {...shield}>
            <Textarea
                autosize
                rows={1}
                maxLength={500}
                value={title}
                aria-label={t('tickets.card.rename_label', { key: card.key })}
                data-test="rename"
                onChange={(e) =>
                    setTitle(e.target.value.replace(/\s*\n\s*/g, ' '))
                }
                onBlur={() => finish(true)}
                onKeyDown={(e) => {
                    if (e.nativeEvent.isComposing) {
                        return;
                    }

                    if (e.key === 'Enter' || e.key === 'Escape') {
                        e.preventDefault();
                        finish(e.key === 'Enter');
                    }
                }}
            />
        </span>
    );
}

/** Ảnh người phụ trách; người sửa được thì bấm vào để giao cho người khác */
export function AssigneeButton({
    project,
    card,
}: {
    project: string;
    card: Card;
}) {
    const t = useT();
    const { members = [] } = usePage().props as Partial<TicketContext>;
    const label = card.assignee?.name ?? t('tickets.unassigned');

    if (!card.can.edit) {
        return (
            <span data-tip={label}>
                <PersonAvatar person={card.assignee} />
                <span className="sr-only">{label}</span>
            </span>
        );
    }

    return (
        <span className="inline-flex" {...shield}>
            <Combobox
                className="kcard__who"
                label={t('tickets.card.assign_label', { name: label })}
                value={card.assignee ? String(card.assignee.id) : NONE}
                options={[
                    { value: NONE, label: t('tickets.unassigned') },
                    ...members.map((m) => personOption(m, t)),
                ]}
                trigger={<PersonAvatar person={card.assignee} />}
                onChange={(v) =>
                    patch(project, card, {
                        assignee_id: v === NONE ? null : Number(v),
                    })
                }
            />
        </span>
    );
}

/** Chọn một giá trị trong danh sách dài (người, Epic) */
function PickDialog({
    title,
    description,
    label,
    value,
    options,
    onSave,
    onClose,
}: {
    title: string;
    description: string;
    label: string;
    value: string;
    options: ComboboxOption[];
    onSave: (value: string) => void;
    onClose: () => void;
}) {
    const t = useT();
    const [picked, setPicked] = useState(value);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <form
                    noValidate
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        onClose();

                        if (picked !== value) {
                            onSave(picked);
                        }
                    }}
                >
                    <div className="field">
                        <Label htmlFor="card-pick">{label}</Label>
                        <Combobox
                            id="card-pick"
                            value={picked}
                            options={options}
                            onChange={setPicked}
                        />
                    </div>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={onClose}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button data-test="card-pick-save">
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Menu con của nút ba chấm */
function Sub({
    icon,
    label,
    test,
    children,
}: {
    icon: ReactNode;
    label: string;
    test: string;
    children: ReactNode;
}) {
    return (
        <DropdownMenuSub>
            <DropdownMenuSubTrigger data-test={test}>
                {icon}
                {label}
            </DropdownMenuSubTrigger>
            <DropdownMenuSubContent
                collisionPadding={8}
                className="max-h-[min(420px,var(--radix-dropdown-menu-content-available-height))] overflow-y-auto"
            >
                {children}
            </DropdownMenuSubContent>
        </DropdownMenuSub>
    );
}

/**
 * Nút bút chì và ba chấm của một ticket (người dùng yêu cầu 25-12-2026 theo Jira): đổi tên, trạng thái, Priority, người,
 * Epic, nhãn, sao chép link và mã, theo dõi, xoá mà không cần mở ticket. Mục nào không có quyền thì không hiện.
 */
export default function CardMenu({
    project,
    card,
    first,
    last,
    className,
    onRename,
}: {
    project: string;
    card: Card;
    /** id thẻ đầu và cuối của cột, nhóm: có thì hiện Lên đầu, Xuống cuối */
    first?: number;
    last?: number;
    className?: string;
    onRename: () => void;
}) {
    const t = useT();
    const status = useStatus();
    const [, copy] = useClipboard();
    const [dialog, setDialog] = useState<
        'assignee' | 'parent' | 'delete' | null
    >(null);
    const context = usePage().props as Partial<TicketContext>;
    const { statuses = [], labels = [], epics = [], members = [] } = context;
    const typeOptions = useTypeOptions();
    /** Loại đổi qua lại được: Task và loại dự án tự thêm */
    const swappable = [
        'task',
        ...(context.ticketTypes ?? []).map((c) => c.key),
    ];
    const url = base(project, card);
    const attached = card.labels.map((l) => l.id);
    // đóng bug cần quyền riêng; Subtask thuộc ticket cha, đổi ở trang ticket
    const cannotClose = card.type === 'bug' && !context.closeBug;
    const hasEpic = !['epic', 'subtask'].includes(card.type);
    const sortable = card.can_move && first !== undefined;

    const copyText = async (text: string) => {
        if (await copy(text)) {
            toast.success(t('common.copied'));
        }
    };
    const move = (place: { above: number | null; below: number | null }) =>
        router.post(`${url}/move`, place, {
            preserveScroll: true,
            preserveState: true,
            onError: showErrors,
        });

    return (
        <span className={cn('card-tools', className)} {...shield}>
            {card.can.edit && (
                <button
                    type="button"
                    className="kanban__btn"
                    aria-label={t('tickets.card.rename_label', {
                        key: card.key,
                    })}
                    data-tip={t('tickets.card.rename')}
                    data-test="card-rename"
                    onClick={onRename}
                >
                    <Pencil aria-hidden="true" />
                </button>
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="kanban__btn"
                        aria-label={t('tickets.card.actions', {
                            key: card.key,
                        })}
                        data-tip={t('tickets.card.more')}
                        data-test="card-menu"
                    >
                        <Ellipsis aria-hidden="true" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {sortable && card.id !== first && (
                        <DropdownMenuItem
                            data-test="card-top"
                            onSelect={() => move({ above: null, below: first })}
                        >
                            <ArrowUpToLine />
                            {t('tickets.card.to_top')}
                        </DropdownMenuItem>
                    )}
                    {sortable && last !== undefined && card.id !== last && (
                        <DropdownMenuItem
                            data-test="card-bottom"
                            onSelect={() => move({ above: last, below: null })}
                        >
                            <ArrowDownToLine />
                            {t('tickets.card.to_bottom')}
                        </DropdownMenuItem>
                    )}
                    {card.can_move && (
                        <Sub
                            icon={<CircleDot />}
                            label={t('tickets.bulk.action.status')}
                            test="card-status"
                        >
                            <DropdownMenuRadioGroup
                                value={card.status}
                                onValueChange={(v) =>
                                    patch(project, card, { status: v })
                                }
                            >
                                {statuses.map((s) => (
                                    <DropdownMenuRadioItem
                                        key={s.key}
                                        value={s.key}
                                        disabled={
                                            cannotClose && s.category === 'done'
                                        }
                                    >
                                        {statusIcon(status(s.key))}
                                        {status(s.key).name}
                                    </DropdownMenuRadioItem>
                                ))}
                            </DropdownMenuRadioGroup>
                        </Sub>
                    )}
                    {card.can.edit && (
                        <>
                            {swappable.includes(card.type) &&
                                swappable.length > 1 && (
                                    <Sub
                                        icon={<Shapes />}
                                        label={t('tickets.type_change')}
                                        test="card-type"
                                    >
                                        <DropdownMenuRadioGroup
                                            value={card.type}
                                            onValueChange={(v) =>
                                                patch(project, card, {
                                                    type: v,
                                                })
                                            }
                                        >
                                            {typeOptions(swappable).map((o) => (
                                                <DropdownMenuRadioItem
                                                    key={o.value}
                                                    value={o.value}
                                                >
                                                    {o.icon}
                                                    {o.label}
                                                </DropdownMenuRadioItem>
                                            ))}
                                        </DropdownMenuRadioGroup>
                                    </Sub>
                                )}
                            <Sub
                                icon={<SignalHigh />}
                                label={t('tickets.bulk.action.priority')}
                                test="card-priority"
                            >
                                <DropdownMenuRadioGroup
                                    value={card.priority ?? NONE}
                                    onValueChange={(v) =>
                                        patch(project, card, {
                                            priority: v === NONE ? null : v,
                                        })
                                    }
                                >
                                    {PRIORITIES.map((p) => (
                                        <DropdownMenuRadioItem
                                            key={p}
                                            value={p}
                                        >
                                            <PriorityIcon level={p} />
                                            {t(`assets.level.${p}`)}
                                        </DropdownMenuRadioItem>
                                    ))}
                                    <DropdownMenuRadioItem value={NONE}>
                                        {t('common.none')}
                                    </DropdownMenuRadioItem>
                                </DropdownMenuRadioGroup>
                            </Sub>
                            <DropdownMenuItem
                                data-test="card-assign"
                                onSelect={() => setDialog('assignee')}
                            >
                                <UserRound />
                                {t('tickets.bulk.action.assignee')}
                            </DropdownMenuItem>
                            {hasEpic && epics.length > 0 && (
                                <DropdownMenuItem
                                    data-test="card-epic"
                                    onSelect={() => setDialog('parent')}
                                >
                                    <Zap />
                                    {t('tickets.card.epic')}
                                </DropdownMenuItem>
                            )}
                            {labels.length > 0 && (
                                <Sub
                                    icon={<Tags />}
                                    label={t('audit.field.labels')}
                                    test="card-labels"
                                >
                                    {labels.map((l) => (
                                        <DropdownMenuCheckboxItem
                                            key={l.id}
                                            checked={attached.includes(l.id)}
                                            onCheckedChange={(on) =>
                                                patch(project, card, {
                                                    labels: on
                                                        ? [...attached, l.id]
                                                        : attached.filter(
                                                              (id) =>
                                                                  id !== l.id,
                                                          ),
                                                })
                                            }
                                        >
                                            <LabelPill
                                                name={l.name}
                                                color={l.color}
                                            />
                                        </DropdownMenuCheckboxItem>
                                    ))}
                                </Sub>
                            )}
                        </>
                    )}
                    {(card.can_move || card.can.edit) && (
                        <DropdownMenuSeparator />
                    )}
                    <DropdownMenuItem
                        data-test="card-copy-link"
                        onSelect={() =>
                            void copyText(`${window.location.origin}${url}`)
                        }
                    >
                        <Link2 />
                        {t('tickets.card.copy_link')}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        data-test="card-copy-key"
                        onSelect={() => void copyText(card.key)}
                    >
                        <Copy />
                        {t('tickets.card.copy_key')}
                    </DropdownMenuItem>
                    {card.can.watch && (
                        <DropdownMenuItem
                            data-test="card-watch"
                            onSelect={() =>
                                router.post(
                                    `${url}/watch`,
                                    { watch: !card.watching },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                        >
                            {card.watching ? <EyeOff /> : <Eye />}
                            {t(
                                card.watching
                                    ? 'tickets.unwatch'
                                    : 'tickets.watch',
                            )}
                        </DropdownMenuItem>
                    )}
                    {card.can.delete && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                data-test="card-delete"
                                onSelect={() => setDialog('delete')}
                            >
                                <Trash2 />
                                {t('tickets.bulk.action.delete')}
                            </DropdownMenuItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
            {dialog === 'assignee' && (
                <PickDialog
                    title={t('tickets.bulk.action.assignee')}
                    description={`${card.key} · ${card.title ?? ''}`}
                    label={t('audit.field.assignee_id')}
                    value={card.assignee ? String(card.assignee.id) : NONE}
                    options={[
                        { value: NONE, label: t('tickets.unassigned') },
                        ...members.map((m) => personOption(m, t)),
                    ]}
                    onSave={(v) =>
                        patch(project, card, {
                            assignee_id: v === NONE ? null : Number(v),
                        })
                    }
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'parent' && (
                <PickDialog
                    title={t('tickets.card.epic')}
                    description={`${card.key} · ${card.title ?? ''}`}
                    label={t('tickets.type.epic')}
                    value={card.epic ? String(card.epic) : NONE}
                    options={[
                        { value: NONE, label: t('tickets.no_epic') },
                        ...epics.map((e) => ({
                            value: String(e.id),
                            label: `${e.key} · ${e.title ?? ''}`,
                        })),
                    ]}
                    onSave={(v) =>
                        patch(project, card, {
                            parent_id: v === NONE ? null : Number(v),
                        })
                    }
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'delete' && (
                <ConfirmDialog
                    title={t('tickets.delete_title', { key: card.key })}
                    description={
                        card.subtasks[1] > 0
                            ? t('tickets.delete_with_subtasks', {
                                  count: card.subtasks[1],
                              })
                            : t('tickets.delete_help')
                    }
                    confirm={t('common.delete')}
                    onClose={() => setDialog(null)}
                    onConfirm={() => {
                        setDialog(null);
                        router.delete(url, {
                            data: { stay: true },
                            preserveScroll: true,
                            preserveState: true,
                        });
                    }}
                />
            )}
        </span>
    );
}
