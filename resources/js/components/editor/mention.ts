import { Extension } from '@tiptap/react';
import { Suggestion } from '@tiptap/suggestion';
import type { SuggestionProps } from '@tiptap/suggestion';
import { matches } from '@/lib/search';
import type { Member } from '@/types/ticket';

const LIMIT = 8;
/** Bề rộng danh sách gợi ý (.editor__mention) */
const WIDTH = 340;

export type MentionState = {
    items: Member[];
    active: number;
    left: number;
    top: number;
    pick: (member: Member) => void;
};

/**
 * Gõ "@" để nhắc tên. Tên chèn vào là chữ thường "@Họ Tên", đúng dạng server đọc (App\WorkItems\Mentions),
 * không phải nút đặc biệt, nên mở bằng Markdown hay qua API vẫn thấy y như vậy.
 */
export function mentionSuggestion({
    members,
    onPick,
    onState,
}: {
    members: () => Member[];
    onPick: (id: number) => void;
    onState: (state: MentionState | null) => void;
}) {
    return Extension.create({
        name: 'mentionSuggestion',
        addProseMirrorPlugins() {
            let state: MentionState | null = null;
            const set = (next: MentionState | null) => {
                state = next;
                onState(next);
            };
            const show = (props: SuggestionProps<Member, Member>) => {
                const frame = props.editor.view.dom
                    .closest('.editor')
                    ?.getBoundingClientRect();
                const caret = props.clientRect?.();

                set(
                    frame && caret
                        ? {
                              items: props.items,
                              active: 0,
                              left: Math.max(
                                  0,
                                  Math.min(
                                      caret.left - frame.left,
                                      frame.width - WIDTH,
                                  ),
                              ),
                              top: caret.bottom - frame.top + 6,
                              pick: props.command,
                          }
                        : null,
                );
            };

            return [
                Suggestion<Member, Member>({
                    editor: this.editor,
                    char: '@',
                    allowSpaces: true,
                    allow: ({ editor }) =>
                        !editor.isActive('codeBlock') &&
                        !editor.isActive('code'),
                    items: ({ query }) =>
                        members()
                            .filter(
                                (m) => query === '' || matches(query, m.name),
                            )
                            .slice(0, LIMIT),
                    command: ({ editor, range, props: member }) => {
                        editor
                            .chain()
                            .focus()
                            .insertContentAt(range, {
                                type: 'text',
                                text: `@${member.name} `,
                            })
                            .run();
                        onPick(member.id);
                    },
                    render: () => ({
                        onStart: show,
                        onUpdate: show,
                        onExit: () => set(null),
                        onKeyDown: ({ event }) => {
                            if (!state || state.items.length === 0) {
                                return false;
                            }

                            const count = state.items.length;

                            if (
                                event.key === 'ArrowDown' ||
                                event.key === 'ArrowUp'
                            ) {
                                const step = event.key === 'ArrowDown' ? 1 : -1;
                                set({
                                    ...state,
                                    active:
                                        (state.active + step + count) % count,
                                });

                                return true;
                            }

                            if (event.key === 'Enter' || event.key === 'Tab') {
                                state.pick(state.items[state.active]);

                                return true;
                            }

                            if (event.key === 'Escape') {
                                // chỉ đóng gợi ý, không đóng hộp thoại chứa ô này
                                event.stopPropagation();
                                set(null);

                                return true;
                            }

                            return false;
                        },
                    }),
                }),
            ];
        },
    });
}
