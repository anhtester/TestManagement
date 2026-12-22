import { useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import PersonRow from '@/components/person-row';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import { personNote } from '@/lib/people';
import { matches } from '@/lib/search';
import { cn } from '@/lib/utils';
import type { Member } from '@/types/ticket';

/** "@" đứng đầu dòng hoặc sau khoảng trắng, rồi tới phần tên đang gõ */
const TRIGGER = /(?:^|[\s(])@([^\n@]{0,40})$/u;
const LIMIT = 8;

/**
 * Ô Markdown có gợi ý @tên thành viên. Người đã chọn được báo qua onMention để server phân biệt hai người trùng tên.
 */
export default function MentionTextarea({
    value,
    members,
    onChange,
    onMention,
    ...props
}: Omit<React.ComponentProps<typeof Textarea>, 'value' | 'onChange'> & {
    value: string;
    members: Member[];
    onChange: (value: string) => void;
    onMention: (id: number) => void;
}) {
    const t = useT();
    const listId = useId();
    const root = useRef<HTMLDivElement>(null);
    /** Phần tên đang gõ sau "@" và vị trí của "@"; null: không gợi ý */
    const [typing, setTyping] = useState<{ q: string; at: number } | null>(
        null,
    );
    const [active, setActive] = useState(0);

    const shown =
        typing === null
            ? []
            : members
                  .filter((m) => typing.q === '' || matches(typing.q, m.name))
                  .slice(0, LIMIT);

    const detect = (el: HTMLTextAreaElement) => {
        const before = el.value.slice(0, el.selectionStart);
        const hit = TRIGGER.exec(before);

        setTyping(
            hit ? { q: hit[1], at: before.length - hit[1].length - 1 } : null,
        );
        setActive(0);
    };

    const pick = (member: Member) => {
        if (typing === null) {
            return;
        }

        const caret = typing.at + member.name.length + 2;
        onChange(
            `${value.slice(0, typing.at)}@${member.name} ${value.slice(typing.at + 1 + typing.q.length)}`,
        );
        onMention(member.id);
        setTyping(null);

        // đợi React ghi chữ mới rồi mới đặt con trỏ sau tên
        requestAnimationFrame(() => {
            const el = root.current?.querySelector('textarea');
            el?.focus();
            el?.setSelectionRange(caret, caret);
        });
    };

    const onKeyDown = (e: KeyboardEvent) => {
        if (shown.length === 0 || e.nativeEvent.isComposing) {
            return;
        }

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const step = e.key === 'ArrowDown' ? 1 : -1;
            setActive((active + step + shown.length) % shown.length);
        } else if (e.key === 'Enter' || e.key === 'Tab') {
            e.preventDefault();
            pick(shown[active]);
        } else if (e.key === 'Escape') {
            // chỉ đóng gợi ý, không đóng hộp thoại chứa ô này
            e.preventDefault();
            e.stopPropagation();
            setTyping(null);
        }
    };

    return (
        <div ref={root} className="relative">
            <Textarea
                autosize
                {...props}
                value={value}
                aria-autocomplete="list"
                aria-controls={shown.length ? listId : undefined}
                aria-activedescendant={
                    shown.length ? `${listId}-${active}` : undefined
                }
                onChange={(e) => {
                    onChange(e.target.value);
                    detect(e.target);
                }}
                onKeyDown={onKeyDown}
                onBlur={() => setTyping(null)}
            />
            {shown.length > 0 && (
                <div
                    className="popover editor__mention"
                    style={{ top: 'calc(100% + 6px)' }}
                >
                    <ul
                        id={listId}
                        role="listbox"
                        aria-label={t('tickets.mention')}
                        className="dropdown__list"
                    >
                        {shown.map((m, i) => (
                            <li
                                key={m.id}
                                id={`${listId}-${i}`}
                                role="option"
                                aria-selected={i === active}
                                className={cn(
                                    'dropdown__opt',
                                    i === active && 'is-active',
                                )}
                                // giữ con trỏ trong ô chữ
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => pick(m)}
                            >
                                <PersonRow
                                    inline
                                    name={m.name}
                                    note={personNote(m, t)}
                                    avatar={m.avatar}
                                />
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
