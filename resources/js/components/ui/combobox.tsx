import * as PopoverPrimitive from '@radix-ui/react-popover';
import { ChevronDown } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import PersonRow from '@/components/person-row';
import { returnFocusForKeyboard } from '@/lib/focus';
import { useT } from '@/lib/i18n';
import { matches, plain } from '@/lib/search';
import { cn } from '@/lib/utils';

export type ComboboxOption = {
    value: string;
    label: string;
    /** Dòng phụ dưới tên; ô tìm cũng dò trong dòng này */
    note?: string;
    /** Có khai (kể cả null) thì mục này là một người: hiện ảnh hoặc chữ cái đầu */
    avatar?: string | null;
    /** Icon đứng trước tên: loại ticket, trạng thái, mức độ, nền tảng */
    icon?: ReactNode;
};

/** Nhiều hơn số này thì dropdown có ô tìm (cùng ngưỡng với design/ui-kit/kit.js) */
const SEARCH_FROM = 8;

/** Số dòng vẽ cùng lúc; danh sách dài hơn (REQ ID, test case) thì gõ để lọc, vẽ hết vài nghìn dòng là khựng */
const SHOWN = 200;

function WithIcon({ option }: { option: ComboboxOption }) {
    return option.icon ? (
        <span className="inline-flex items-center gap-2">
            {option.icon}
            <span>{option.label}</span>
        </span>
    ) : (
        option.label
    );
}

/**
 * Dropdown có ô tìm kiếm theo UI Kit (kit.js, select[data-tm-select]). Dùng cho danh sách dài hoặc danh sách
 * tăng theo dữ liệu (người dùng, project, module); danh sách ngắn cố định thì ô tìm tự ẩn.
 * searchable: luôn hiện ô tìm dù danh sách đang ngắn.
 */
export function Combobox({
    id,
    value,
    options,
    onChange,
    placeholder,
    searchable,
    invalid,
    className,
    trigger,
    label,
    onOpen,
    loading,
}: {
    id?: string;
    value: string;
    options: ComboboxOption[];
    onChange: (value: string) => void;
    placeholder?: string;
    searchable?: boolean;
    invalid?: boolean;
    className?: string;
    /** Nút bấm riêng thay cho ô chọn: className là toàn bộ kiểu của nút, label là tên đọc lên */
    trigger?: ReactNode;
    label?: string;
    /** Gọi khi mở danh sách, để tải lựa chọn lúc cần; loading: đang tải */
    onOpen?: () => void;
    loading?: boolean;
}) {
    const t = useT();
    const listId = useId();
    const search = useRef<HTMLInputElement>(null);
    const list = useRef<HTMLUListElement>(null);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);

    const hasSearch = searchable || options.length >= SEARCH_FROM;
    const found = query.trim()
        ? options.filter((o) => matches(query.trim(), o.label, o.note))
        : options;
    // mục đang chọn, đang trỏ nằm sâu trong danh sách thì vẽ tới đó
    const shown = found.slice(0, Math.max(SHOWN, active + 50));
    const selected = options.find((o) => o.value === value);
    const optionId = (i: number) => `${listId}-${i}`;

    // mục đang trỏ luôn nằm trong vùng nhìn thấy của danh sách
    useEffect(() => {
        if (open) {
            list.current
                ?.querySelector('.is-active')
                ?.scrollIntoView({ block: 'nearest' });
        }
    }, [open, active, query]);

    const toggle = (next: boolean) => {
        if (next) {
            onOpen?.();
            setQuery('');
            setActive(
                Math.max(
                    0,
                    options.findIndex((o) => o.value === value),
                ),
            );
        }

        setOpen(next);
    };

    const choose = (option: ComboboxOption | undefined) => {
        if (!option) {
            return;
        }

        setOpen(false);

        if (option.value !== value) {
            onChange(option.value);
        }
    };

    const onKeyDown = (e: KeyboardEvent) => {
        if (e.nativeEvent.isComposing) {
            return; // đang gõ dấu tiếng Việt bằng bộ gõ
        }

        const last = shown.length - 1;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive(Math.min(last, active + 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive(Math.max(0, active - 1));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            choose(shown[active]);
        } else if (e.key === 'Tab') {
            setOpen(false);
        } else if (!hasSearch && e.key.length === 1) {
            // danh sách ngắn: gõ chữ đầu để nhảy tới lựa chọn
            const hit = shown.findIndex((o) =>
                plain(o.label).startsWith(plain(e.key)),
            );

            if (hit >= 0) {
                setActive(hit);
            }
        }
    };

    return (
        // modal: danh sách vẫn cuộn được khi dropdown nằm trong hộp thoại
        <PopoverPrimitive.Root open={open} onOpenChange={toggle} modal>
            <PopoverPrimitive.Trigger
                id={id}
                role="combobox"
                aria-controls={open ? listId : undefined}
                aria-invalid={invalid || undefined}
                aria-label={label}
                data-tip={trigger ? label : undefined}
                className={trigger ? className : cn(
                    'select dropdown__trigger w-full aria-invalid:border-[var(--fail)] data-[state=open]:border-[var(--accent)] data-[state=open]:shadow-[var(--ring-field)] [&[data-state=open]>svg]:rotate-180',
                    className,
                )}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        toggle(true);
                    }
                }}
            >
                {trigger ?? (<>
                <span
                    className={cn(
                        'dropdown__value',
                        !selected && 'is-placeholder',
                    )}
                >
                    {selected?.avatar !== undefined ? (
                        <PersonRow
                            compact
                            name={selected.label}
                            avatar={selected.avatar}
                        />
                    ) : selected?.icon ? (
                        <WithIcon option={selected} />
                    ) : (
                        (selected?.label ?? placeholder)
                    )}
                </span>
                <ChevronDown
                    className="dropdown__chev size-4"
                    aria-hidden="true"
                />
                </>)}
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
                        width: 'max-content',
                        minWidth: 'var(--radix-popover-trigger-width)',
                        maxWidth:
                            'min(480px, var(--radix-popover-content-available-width))',
                    }}
                    onOpenAutoFocus={(e) => {
                        e.preventDefault();
                        (search.current ?? list.current)?.focus({
                            preventScroll: true,
                        });
                    }}
                >
                    {hasSearch && (
                        <input
                            ref={search}
                            type="text"
                            className="input dropdown__search"
                            role="combobox"
                            aria-expanded="true"
                            aria-autocomplete="list"
                            aria-controls={listId}
                            aria-activedescendant={
                                shown.length ? optionId(active) : undefined
                            }
                            aria-label={t('common.search')}
                            placeholder={t('common.search')}
                            autoComplete="off"
                            value={query}
                            onChange={(e) => {
                                setQuery(e.target.value);
                                setActive(0);
                            }}
                            onKeyDown={onKeyDown}
                        />
                    )}
                    <ul
                        ref={list}
                        id={listId}
                        role="listbox"
                        tabIndex={-1}
                        className="dropdown__list"
                        aria-activedescendant={
                            !hasSearch && shown.length
                                ? optionId(active)
                                : undefined
                        }
                        onKeyDown={onKeyDown}
                    >
                        {shown.map((o, i) => (
                            <li
                                key={o.value}
                                id={optionId(i)}
                                role="option"
                                aria-selected={o.value === value}
                                className={cn(
                                    'dropdown__opt',
                                    i === active && 'is-active',
                                )}
                                onMouseMove={() => i !== active && setActive(i)}
                                onClick={() => choose(o)}
                            >
                                {o.avatar !== undefined ? (
                                    <PersonRow
                                        name={o.label}
                                        note={o.note}
                                        avatar={o.avatar}
                                    />
                                ) : o.note ? (
                                    <span className="grid">
                                        <WithIcon option={o} />
                                        <span className="text-[var(--muted)]">
                                            {o.note}
                                        </span>
                                    </span>
                                ) : (
                                    <WithIcon option={o} />
                                )}
                            </li>
                        ))}
                        {shown.length === 0 && (
                            <li
                                className="dropdown__empty"
                                role="presentation"
                            >
                                {t(
                                    loading
                                        ? 'common.loading'
                                        : 'common.no_results',
                                )}
                            </li>
                        )}
                        {shown.length > 0 &&
                            (loading || found.length > shown.length) && (
                                <li
                                    className="dropdown__empty"
                                    role="presentation"
                                >
                                    {loading
                                        ? t('common.loading')
                                        : t('common.type_to_find', {
                                              count: found.length,
                                          })}
                                </li>
                            )}
                    </ul>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
