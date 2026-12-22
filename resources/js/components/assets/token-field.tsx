import { X } from 'lucide-react';
import { useId, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';
import { matches } from '@/lib/search';

/**
 * Ô nhập nhiều giá trị dạng chip (tag, REQ ID): gõ rồi Enter hoặc dấu phẩy để thêm, Backspace ở ô trống để bỏ chip cuối.
 * Gợi ý lấy từ giá trị đang có trong dự án; giá trị mới vẫn thêm được.
 */
export default function TokenField({
    id,
    value,
    onChange,
    suggestions,
    normalize = (v) => v.trim(),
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
    placeholder?: string;
    invalid?: boolean;
    describedBy?: string;
}) {
    const t = useT();
    const listId = useId();
    const [text, setText] = useState('');
    const [active, setActive] = useState(0);
    const shown =
        text.trim() === ''
            ? []
            : suggestions
                  .filter(
                      (s) =>
                          !value.includes(s.value) &&
                          (matches(text, s.value) ||
                              (s.label ? matches(text, s.label) : false)),
                  )
                  .slice(0, 8);

    const add = (raw: string) => {
        const next = normalize(raw);

        if (next !== '' && !value.includes(next)) {
            onChange([...value, next]);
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
            add(shown[active]?.value ?? text);
        } else if (e.key === 'Escape' && text) {
            e.stopPropagation();
            setText('');
        } else if (e.key === 'Backspace' && text === '' && value.length > 0) {
            onChange(value.slice(0, -1));
        }
    };

    return (
        <div className="grid gap-2">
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
            <div className="relative">
                <Input
                    id={id}
                    value={text}
                    autoComplete="off"
                    role="combobox"
                    aria-expanded={shown.length > 0}
                    aria-controls={listId}
                    aria-activedescendant={
                        shown.length > 0 ? `${listId}-${active}` : undefined
                    }
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    placeholder={placeholder}
                    onChange={(e) => {
                        setText(e.target.value);
                        setActive(0);
                    }}
                    onKeyDown={onKey}
                    // rời ô mà còn chữ: thêm luôn, khỏi mất
                    onBlur={() => text.trim() && add(text)}
                />
                {shown.length > 0 && (
                    <ul
                        id={listId}
                        role="listbox"
                        className="dropdown__list popover token__list"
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
                                    <span className="font-mono">{s.value}</span>
                                    {s.label && (
                                        <span className="text-[var(--muted)]">
                                            {s.label}
                                        </span>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}
