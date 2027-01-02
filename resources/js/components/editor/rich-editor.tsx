import Image from '@tiptap/extension-image';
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
import { commandKey } from '@/lib/keys';
import { useT } from '@/lib/i18n';
import { LinkFollowsText } from '@/lib/link-text';
import { applyMarkdownTool } from '@/lib/markdown-tools';
import type { MarkdownTool } from '@/lib/markdown-tools';
import { cellToMarkdown, keepSigns } from '@/lib/markdown';
import { personNote } from '@/lib/people';
import { cn } from '@/lib/utils';

/** Ảnh hiện được trong nội dung (cùng danh sách xem ngay của file đính kèm) */
const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

/** Chữ dán vào trông như viết bằng Markdown: chuyển thành định dạng luôn */
const LOOKS_LIKE_MARKDOWN =
    /^(#{1,6} |[-*+] |\d+[.)] |> |```|\|.+\|)|\*\*[^*\n]+\*\*|\[[^\]\n]+\]\(https?:/m;

/** Phím tắt khi gõ thẳng Markdown, giống trình soạn thảo */
const RAW_KEYS: Record<string, MarkdownTool> = {
    b: 'bold',
    i: 'italic',
    e: 'code',
};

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
    onImage,
    invalid,
    autoFocus,
    basic = false,
    exact = false,
}: RichTextProps & { labelId: string }) {
    const t = useT();
    // dữ liệu nhập từ bảng của repo skills xuống dòng bằng <br>; cả file thì <br> trong ô bảng phải còn nguyên
    const load = (markdown: string) => {
        const lines = exact ? markdown : cellToMarkdown(markdown);

        return toEditor(basic ? keepSigns(lines) : lines);
    };
    const [mention, setMention] = useState<MentionState | null>(null);
    /** Bản Markdown trình soạn thảo vừa báo ra, để biết khi nào value bị đổi từ bên ngoài */
    const emitted = useRef(value);
    const current = useRef<Editor | null>(null);
    // trình soạn thảo chỉ tạo một lần nên phải gọi qua đây để luôn dùng hàm mới nhất
    const latest = useRef({ onChange, onMention, onFiles, onImage, members });
    useEffect(() => {
        latest.current = { onChange, onMention, onFiles, onImage, members };
    });

    /** Ảnh vào nội dung (khi ô cho phép), file khác vào danh sách đính kèm. Trả về false nếu không có gì để nhận. */
    const takeFiles = (files: File[], at?: number): boolean => {
        const { onFiles: attach, onImage: embed } = latest.current;
        const images = embed
            ? files.filter((f) => IMAGE_TYPES.includes(f.type))
            : [];
        const others = files.filter((f) => !images.includes(f));

        if (images.length > 0 && embed) {
            const chain = current.current?.chain().focus();
            images.forEach((file) => {
                const node = {
                    type: 'image',
                    attrs: { src: embed(file), alt: file.name },
                };
                if (at === undefined) {
                    chain?.insertContent(node);
                } else {
                    chain?.insertContentAt(at, node);
                }
            });
            chain?.run();
        }

        if (others.length > 0 && attach) {
            attach(others);
        }

        return images.length > 0 || (others.length > 0 && !!attach);
    };

    const [extensions] = useState(() => [
        StarterKit.configure({
            underline: false, // Markdown không có gạch chân
            heading: { levels: [1, 2, 3, 4, 5, 6] }, // thanh công cụ chỉ có 3 cấp, nội dung viết sẵn có thể sâu hơn
            link: { openOnClick: false, autolink: true },
        }),
        TableKit.configure({ table: { resizable: false } }),
        TaskList,
        TaskItem.configure({ nested: true }),
        Placeholder.configure({ placeholder: placeholder ?? '' }),
        // ảnh trong nội dung: comment có ảnh dán vào
        Image.configure({ HTMLAttributes: { class: 'md__img' } }),
        Markdown,
        LinkFollowsText,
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
                style: `min-height: ${rows * 24 + 24}px`,
            },
            // kéo file thả vào ô: ảnh nằm đúng chỗ thả
            handleDrop: (view, event) => {
                const files = [
                    ...((event as DragEvent).dataTransfer?.files ?? []),
                ];
                const at = view.posAtCoords({
                    left: (event as DragEvent).clientX,
                    top: (event as DragEvent).clientY,
                })?.pos;

                if (files.length > 0 && takeFiles(files, at)) {
                    event.preventDefault();

                    return true;
                }

                return false;
            },
            // Ctrl+Enter là để form gửi, không chèn xuống dòng
            handleKeyDown: (_, event) =>
                event.key === 'Enter' && (event.ctrlKey || event.metaKey),
            handlePaste: (_, event) => {
                const data = event.clipboardData;
                const files = [...(data?.files ?? [])];

                if (files.length > 0 && takeFiles(files)) {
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
    /** Mở ra rồi lưu lại sẽ khác bản đang có, dù chưa sửa gì */
    const [rewrites] = useState(
        () =>
            exact &&
            value.trim() !== '' &&
            fromEditor(editor.getMarkdown()) !==
                value.replace(/\r\n?/g, '\n').trim(),
    );
    const [raw, setRaw] = useState(rewrites);
    // ô mở ra để gõ ngay (trả lời comment, ghi kết quả): đưa con trỏ vào khi trình soạn thảo đã sẵn sàng
    useEffect(() => {
        if (autoFocus && editor) {
            requestAnimationFrame(() => editor.commands.focus('end'));
        }
    }, [autoFocus, editor]);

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
            className={cn('editor', (invalid || over) && 'is-invalid')}
            data-test={`editor-${id}`}
            onKeyDown={(e) => {
                const tool =
                    raw && commandKey(e) && !e.shiftKey && !e.altKey
                        ? RAW_KEYS[e.key.toLowerCase()]
                        : undefined;

                if (tool && e.target instanceof HTMLTextAreaElement) {
                    e.preventDefault();
                    applyMarkdownTool(e.target, tool);
                }
            }}
        >
            <EditorToolbar
                id={id}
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
            {rewrites && (
                <p className="editor__note">
                    {t(raw ? 'editor.exact_raw' : 'editor.exact_rich')}
                </p>
            )}
            {over && (
                <p className="editor__limit" role="alert">
                    {t('editor.too_long', { count: value.length - maxLength })}
                </p>
            )}
        </div>
    );
}
