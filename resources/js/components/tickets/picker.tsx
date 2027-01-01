import * as PopoverPrimitive from '@radix-ui/react-popover';
import { Command } from 'cmdk';
import { Check } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { returnFocusForKeyboard } from '@/lib/focus';
import { useT } from '@/lib/i18n';
import { answerOf } from '@/lib/lookup';
import type { Lookup } from '@/lib/lookup';
import { matches } from '@/lib/search';

/** Chờ người dùng ngừng gõ rồi mới hỏi server */
const TYPING_MS = 200;

/** Khung chung: nút mở, ô tìm, danh sách; đi bằng phím mũi tên và Enter */
function PickerPopover({
    trigger,
    placeholder,
    query,
    onQuery,
    open,
    onOpenChange,
    children,
}: {
    trigger: ReactNode;
    placeholder: string;
    query: string;
    onQuery: (q: string) => void;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    children: ReactNode;
}) {
    return (
        <PopoverPrimitive.Root open={open} onOpenChange={onOpenChange} modal>
            <PopoverPrimitive.Trigger asChild>
                {trigger}
            </PopoverPrimitive.Trigger>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    onCloseAutoFocus={returnFocusForKeyboard}
                    align="start"
                    sideOffset={6}
                    collisionPadding={8}
                    className="popover"
                    // vị trí do Radix đặt ở khung ngoài
                    style={{
                        position: 'static',
                        width: 'min(420px, calc(100vw - 16px))',
                    }}
                >
                    <Command shouldFilter={false} loop label={placeholder}>
                        <Command.Input
                            autoFocus
                            value={query}
                            onValueChange={onQuery}
                            maxLength={100}
                            placeholder={placeholder}
                            className="input dropdown__search"
                        />
                        <Command.List className="dropdown__list">
                            {children}
                        </Command.List>
                    </Command>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}

export type Candidate = {
    id: number;
    key: string;
    title: string | null;
    /** Điều cần biết trước khi chọn: requirement đang thuộc Story khác */
    note?: string | null;
};

/** Tìm ticket, requirement hoặc test case để gắn; hỏi server theo chữ đang gõ */
export function CandidatePicker({
    project,
    kind,
    trigger,
    placeholder,
    exclude = [],
    onPick,
}: {
    project: string;
    kind: 'ticket' | 'parent' | 'requirement' | 'test_case';
    trigger: ReactNode;
    placeholder: string;
    exclude?: number[];
    onPick: (item: Candidate) => void;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [found, setFound] = useState<Lookup<Candidate[]> | null>(null);
    const [failed, setFailed] = useState(false);
    // chuỗi, để đổi mảng mà không đổi nội dung thì không tải lại
    const skip = exclude.join(',');

    useEffect(() => {
        if (!open) {
            return;
        }

        const abort = new AbortController();
        const q = query.trim();
        const timer = setTimeout(() => {
            fetch(
                `/projects/${project}/tickets/candidates?${new URLSearchParams({ kind, q, exclude: skip })}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: abort.signal,
                },
            )
                .then((res) =>
                    res.ok
                        ? res.json()
                        : Promise.reject(new Error(res.statusText)),
                )
                .then((body: { data: Candidate[] }) => {
                    setFound({ q, rows: body.data });
                    setFailed(false);
                })
                .catch(() => !abort.signal.aborted && setFailed(true));
        }, TYPING_MS);

        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [open, query, project, kind, skip]);

    const rows = answerOf(found, query);
    const shown = (rows ?? []).filter((c) => !exclude.includes(c.id));

    return (
        <PickerPopover
            trigger={trigger}
            placeholder={placeholder}
            query={query}
            onQuery={setQuery}
            open={open}
            onOpenChange={setOpen}
        >
            {shown.map((c) => (
                <Command.Item
                    key={c.id}
                    value={String(c.id)}
                    className="dropdown__opt"
                    onSelect={() => {
                        setOpen(false);
                        setQuery('');
                        onPick(c);
                    }}
                >
                    <span className="grid gap-0.5">
                        <strong className="font-mono">{c.key}</strong>
                        <span>
                            {(c.title ?? '')
                                .replace(/<br\s*\/?>/gi, ' ')
                                .replace(/[*`~]/g, '')}
                        </span>
                        {c.note && (
                            <span className="text-[var(--muted)]">
                                {c.note}
                            </span>
                        )}
                    </span>
                </Command.Item>
            ))}
            {shown.length === 0 && (
                <p
                    className="dropdown__empty"
                    role={failed ? 'alert' : 'status'}
                >
                    {failed
                        ? t('search.failed')
                        : rows === null
                          ? `${t('common.loading')}…`
                          : t('common.no_results')}
                </p>
            )}
        </PickerPopover>
    );
}

/** Chọn nhiều mục trong danh sách có sẵn (nhãn). Báo lại khi đóng, để không gửi từng lần tick. */
export function MultiPicker<T extends { id: number; name: string }>({
    trigger,
    placeholder,
    options,
    value,
    render,
    onChange,
}: {
    trigger: ReactNode;
    placeholder: string;
    options: T[];
    value: number[];
    render: (option: T) => ReactNode;
    onChange: (ids: number[]) => void;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [draft, setDraft] = useState(value);
    const shown = options.filter((o) => query === '' || matches(query, o.name));

    const toggle = (next: boolean) => {
        setOpen(next);

        if (next) {
            setDraft(value);
            setQuery('');
        } else if (
            draft.length !== value.length ||
            draft.some((id) => !value.includes(id))
        ) {
            onChange(draft);
        }
    };

    return (
        <PickerPopover
            trigger={trigger}
            placeholder={placeholder}
            query={query}
            onQuery={setQuery}
            open={open}
            onOpenChange={toggle}
        >
            {shown.map((o) => {
                const checked = draft.includes(o.id);

                return (
                    <Command.Item
                        key={o.id}
                        value={String(o.id)}
                        className="dropdown__opt"
                        onSelect={() =>
                            setDraft(
                                checked
                                    ? draft.filter((id) => id !== o.id)
                                    : [...draft, o.id],
                            )
                        }
                    >
                        <span className="flex items-center gap-3">
                            <Check
                                className={`size-4 shrink-0 ${checked ? '' : 'invisible'}`}
                                aria-hidden="true"
                            />
                            {render(o)}
                            <span className="sr-only">
                                {checked && t('tickets.selected')}
                            </span>
                        </span>
                    </Command.Item>
                );
            })}
            {shown.length === 0 && (
                <p className="dropdown__empty" role="status">
                    {t('common.no_results')}
                </p>
            )}
        </PickerPopover>
    );
}
