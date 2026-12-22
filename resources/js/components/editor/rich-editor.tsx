import { TaskItem, TaskList } from '@tiptap/extension-list';
import { TableKit } from '@tiptap/extension-table';
import { Placeholder } from '@tiptap/extensions';
import { Markdown } from '@tiptap/markdown';
import { EditorContent, useEditor } from '@tiptap/react';
import type { Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { useEffect, useRef, useState } from 'react';
import { mentionSuggestion } from '@/components/editor/mention';
import type { MentionState } from '@/components/editor/mention';
import type { RichTextProps } from '@/components/editor/rich-text';
import EditorToolbar from '@/components/editor/toolbar';
import PersonRow from '@/components/person-row';
import MentionTextarea from '@/components/tickets/mention-textarea';
import { fromEditor, toEditor } from '@/lib/editor-markdown';
import { useT } from '@/lib/i18n';
import { cellToMarkdown } from '@/lib/markdown';
import { personNote } from '@/lib/people';
import { cn } from '@/lib/utils';

/** Chữ dán vào trông như viết bằng Markdown: chuyển thành định dạng luôn */
const LOOKS_LIKE_MARKDOWN =
    /^(#{1,6} |[-*+] |\d+[.)] |> |```|\|.+\|)|\*\*[^*\n]+\*\*|\[[^\]\n]+\]\(https?:/m;

// dữ liệu nhập từ bảng của repo skills xuống dòng bằng <br>
const load = (value: string) => toEditor(cellToMarkdown(value));

/** Trình soạn thảo có định dạng, đọc và ghi Markdown. Nạp chậm qua rich-text.tsx, đừng import thẳng file này. */
export default function RichEditor({
    id,
    labelId,
    value,
    onChange,
    rows = 4,
    maxLength,
    placeholder,
    members = [],
    onMention,
    onFiles,
    invalid,
    autoFocus,
    basic = false,
    compact = false,
}: RichTextProps & { labelId: string }) {
    const t = useT();
    const [raw, setRaw] = useState(false);
    const [mention, setMention] = useState<MentionState | null>(null);
    /** Bản Markdown trình soạn thảo vừa báo ra, để biết khi nào value bị đổi từ bên ngoài */
    const emitted = useRef(value);
    const current = useRef<Editor | null>(null);
    // trình soạn thảo chỉ tạo một lần nên phải gọi qua đây để luôn dùng hàm mới nhất
    const latest = useRef({ onChange, onMention, onFiles, members });
    useEffect(() => {
        latest.current = { onChange, onMention, onFiles, members };
    });

    const [extensions] = useState(() => [
        StarterKit.configure({
            underline: false, // Markdown không có gạch chân
            heading: { levels: [1, 2, 3] },
            link: { openOnClick: false, autolink: true },
        }),
        TableKit.configure({ table: { resizable: false } }),
        TaskList,
        TaskItem.configure({ nested: true }),
        Placeholder.configure({ placeholder: placeholder ?? '' }),
        Markdown,
        mentionSuggestion({
            members: () => latest.current.members,
            onPick: (person) => latest.current.onMention?.(person),
            onState: setMention,
        }),
    ]);

    const editor = useEditor({
        extensions,
        content: load(value),
        contentType: 'markdown',
        injectCSS: false, // kiểu nằm ở UI Kit
        autofocus: autoFocus ? 'end' : false,
        editorProps: {
            attributes: {
                id,
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-labelledby': labelId,
                class: 'md editor__content',
                // ô gọn: cao đúng một dòng, nội dung dài thì tự cao lên (tới 60vh rồi cuộn)
                ...(compact
                    ? {}
                    : { style: `min-height: ${rows * 24 + 24}px` }),
            },
            // Ctrl+Enter là để form gửi, không chèn xuống dòng
            handleKeyDown: (_, event) =>
                event.key === 'Enter' && (event.ctrlKey || event.metaKey),
            handlePaste: (_, event) => {
                const data = event.clipboardData;
                const files = [...(data?.files ?? [])];

                if (files.length > 0 && latest.current.onFiles) {
                    latest.current.onFiles(files);

                    return true;
                }

                const text = data?.getData('text/plain') ?? '';

                if (
                    data?.getData('text/html') ||
                    !LOOKS_LIKE_MARKDOWN.test(text) ||
                    current.current?.isActive('codeBlock')
                ) {
                    return false;
                }

                return (
                    current.current?.commands.insertContent(toEditor(text), {
                        contentType: 'markdown',
                    }) ?? false
                );
            },
        },
        onUpdate: ({ editor: e }) => {
            const markdown = e.isEmpty ? '' : fromEditor(e.getMarkdown());
            emitted.current = markdown;
            latest.current.onChange(markdown);
        },
    });
    useEffect(() => {
        current.current = editor;
    }, [editor]);

    // form tự xoá trống sau khi gửi, hoặc vừa sửa ở chế độ Markdown
    useEffect(() => {
        if (!raw && value !== emitted.current) {
            emitted.current = value;
            editor.commands.setContent(load(value), {
                contentType: 'markdown',
                emitUpdate: false,
            });
        }
    }, [editor, raw, value]);

    const over = maxLength !== undefined && value.length > maxLength;

    return (
        <div
            className={cn(
                'editor',
                compact && 'editor--compact',
                (invalid || over) && 'is-invalid',
            )}
            data-test={`editor-${id}`}
        >
            <EditorToolbar
                editor={editor}
                basic={basic}
                raw={raw}
                onRaw={() => setRaw((r) => !r)}
            />
            {raw ? (
                <MentionTextarea
                    id={id}
                    rows={Math.max(rows, 6)}
                    className="editor__raw"
                    aria-labelledby={labelId}
                    members={members}
                    value={value}
                    placeholder={placeholder}
                    onChange={onChange}
                    onMention={(person) => onMention?.(person)}
                />
            ) : (
                <EditorContent editor={editor} className="editor__body" />
            )}
            {!raw && mention && mention.items.length > 0 && (
                <div
                    className="popover editor__mention"
                    style={{ left: mention.left, top: mention.top }}
                >
                    <ul
                        role="listbox"
                        aria-label={t('tickets.mention')}
                        className="dropdown__list"
                    >
                        {mention.items.map((m, i) => (
                            <li
                                key={m.id}
                                role="option"
                                aria-selected={i === mention.active}
                                className={cn(
                                    'dropdown__opt',
                                    i === mention.active && 'is-active',
                                )}
                                // giữ con trỏ trong ô chữ
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => mention.pick(m)}
                            >
                                <PersonRow
                                    name={m.name}
                                    note={personNote(m, t)}
                                    avatar={m.avatar}
                                />
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {over && (
                <p className="editor__limit" role="alert">
                    {t('editor.too_long', { count: value.length - maxLength })}
                </p>
            )}
        </div>
    );
}
