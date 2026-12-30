import * as PopoverPrimitive from '@radix-ui/react-popover';
import { X } from 'lucide-react';
import { useId, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';
import { matches } from '@/lib/search';

/** Số gợi ý hiện cùng lúc; nhiều hơn thì gõ để lọc */
const SHOWN = 50;

/**
 * Ô nhập nhiều giá trị dạng chip (tag, REQ ID): gõ rồi Enter hoặc dấu phẩy để thêm, Backspace ở ô trống để bỏ chip cuối.
 * Gợi ý lấy từ giá trị đang có trong dự án, hiện ngay khi bấm vào ô, gõ để lọc (người dùng báo 22-12-2026: không tìm được
 * mã đang có để chọn); giá trị mới vẫn thêm được. Danh sách nổi trên cùng (portal) nên không bị khung hộp thoại cắt.
 */
export default function TokenField({
    id,
    value,
    onChange,
    suggestions,
    normalize = (v) => v.trim(),
    complete,
    placeholder,
    invalid,
    describedBy,
}: {
    id: string;
    value: string[];
    onChange: (next: string[]) => void;
    suggestions: { value: string; label?: string | null }[];
    /** Sửa giá trị gõ vào cho đúng dạng: thêm @ cho tag, viết hoa REQ ID */
    normalize?: (raw: string) => string;
    /**
     * Dạng của một giá trị gõ đủ. Gõ đủ thì chính chữ vừa gõ đứng đầu danh sách, Enter là thêm đúng chữ đó: gõ @Smoke không bị
     * đổi thành @smoke, gõ @Login không bị đổi thành @LoginPage (người dùng báo 30-12-2026). Mục khác chọn bằng mũi tên hoặc chuột.
     */
    complete?: RegExp;
    placeholder?: string;
    invalid?: boolean;
    describedBy?: string;
}) {
    const t = useT();
    const listId = useId();
    const [text, setText] = useState('');
    const [active, setActive] = useState(0);
    const [focused, setFocused] = useState(false);
    const typed = normalize(text);
    const isWhole = text.trim() !== '' && !!complete?.test(typed);
    const isNew =
        isWhole &&
        !value.includes(typed) &&
        !suggestions.some((s) => s.value === typed);
    const found = suggestions
        .filter(
            (s) =>
                !value.includes(s.value) &&
                (text.trim() === '' ||
                    matches(text, s.value) ||
                    (s.label ? matches(text, s.label) : false)),
        )
        .sort((a, b) =>
            isWhole ? +(b.value === typed) - +(a.value === typed) : 0,
        )
        .slice(0, SHOWN);
    const shown = isNew
        ? [{ value: typed, label: t('assets.token_new') }, ...found]
        : found;
    const open = focused && shown.length > 0;

    const add = (raw: string) => {
        const next = normalize(raw);

        if (next !== '' && !value.includes(next)) {
            // chỉ khác chữ hoa, thường thì là sửa lại cách viết, không phải thêm một mục nữa
            onChange([
                ...value.filter((v) => v.toLowerCase() !== next.toLowerCase()),
                next,
            ]);
        }

        setText('');
        setActive(0);
    };

    const onKey = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowDown' && shown.length > 0) {
            e.preventDefault();
            setActive((active + 1) % shown.length);
        } else if (e.key === 'ArrowUp' && shown.length > 0) {
            e.preventDefault();
            setActive((active - 1 + shown.length) % shown.length);
        } else if ((e.key === 'Enter' || e.key === ',') && text.trim()) {
            e.preventDefault();
            add(
                isWhole && active === 0
                    ? typed
                    : (shown[active]?.value ?? text),
            );
        } else if (e.key === 'Escape' && (text || open)) {
            // đóng danh sách trước, không đóng cả hộp thoại
            e.stopPropagation();
            setText('');
            setFocused(false);
        } else if (e.key === 'Backspace' && text === '' && value.length > 0) {
            onChange(value.slice(0, -1));
        }
    };

    return (
        <div className="grid gap-2">
            <PopoverPrimitive.Root open={open}>
                <PopoverPrimitive.Anchor asChild>
                    <Input
                        id={id}
                        value={text}
                        autoComplete="off"
                        role="combobox"
                        aria-expanded={open}
                        aria-controls={listId}
                        aria-activedescendant={
                            open ? `${listId}-${active}` : undefined
                        }
                        aria-invalid={invalid || undefined}
                        aria-describedby={describedBy}
                        placeholder={placeholder}
                        onChange={(e) => {
                            setText(e.target.value);
                            setActive(0);
                        }}
                        onKeyDown={onKey}
                        onFocus={() => setFocused(true)}
                        onClick={() => setFocused(true)}
                        // rời ô mà còn chữ: thêm luôn, khỏi mất
                        onBlur={() => {
                            setFocused(false);

                            if (text.trim()) {
                                add(text);
                            }
                        }}
                    />
                </PopoverPrimitive.Anchor>
                <PopoverPrimitive.Portal>
                    <PopoverPrimitive.Content
                        align="start"
                        sideOffset={6}
                        collisionPadding={8}
                        // con trỏ ở lại ô nhập để gõ tiếp
                        onOpenAutoFocus={(e) => e.preventDefault()}
                        onCloseAutoFocus={(e) => e.preventDefault()}
                        className="popover"
                        style={{
                            position: 'static',
                            width: 'var(--radix-popover-trigger-width)',
                        }}
                    >
                        <ul
                            id={listId}
                            role="listbox"
                            className="dropdown__list token__list"
                        >
                            {shown.map((s, i) => (
                                <li
                                    key={s.value}
                                    id={`${listId}-${i}`}
                                    role="option"
                                    aria-selected={i === active}
                                    className="dropdown__opt"
                                    // bấm chuột không làm ô mất focus trước khi chọn
                                    onMouseDown={(e) => {
                                        e.preventDefault();
                                        add(s.value);
                                    }}
                                >
                                    <span className="grid">
                                        <span className="font-mono">
                                            {s.value}
                                        </span>
                                        {s.label && (
                                            <span className="text-[var(--muted)]">
                                                {s.label}
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </PopoverPrimitive.Content>
                </PopoverPrimitive.Portal>
            </PopoverPrimitive.Root>
            {/* mã đã chọn nằm dưới ô: chọn thêm không đẩy ô nhập xuống (người dùng báo 22-12-2026) */}
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-2" aria-label={placeholder}>
                    {value.map((v) => (
                        <li key={v} className="pill pill-no-dot pill-accent">
                            <span className="font-mono">{v}</span>
                            <button
                                type="button"
                                className="token__remove"
                                aria-label={t('common.remove_item', {
                                    name: v,
                                })}
                                onClick={() =>
                                    onChange(value.filter((x) => x !== v))
                                }
                            >
                                <X className="size-4" aria-hidden="true" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
