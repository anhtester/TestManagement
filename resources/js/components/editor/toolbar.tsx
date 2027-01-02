import * as PopoverPrimitive from '@radix-ui/react-popover';
import { getMarkRange } from '@tiptap/react';
import { useEditorState } from '@tiptap/react';
import type { Editor } from '@tiptap/react';
import {
    BetweenHorizontalStart,
    BetweenVerticalStart,
    Bold,
    ChevronDown,
    Code,
    Columns3,
    FileCode2,
    Italic,
    Link,
    List,
    ListOrdered,
    ListTodo,
    Minus,
    Quote,
    Redo2,
    Rows3,
    SquareCode,
    Strikethrough,
    Table,
    Trash2,
    Undo2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { returnFocusForKeyboard } from '@/lib/focus';
import { useT } from '@/lib/i18n';
import { keyText } from '@/lib/keys';
import { applyMarkdownTool } from '@/lib/markdown-tools';
import type { MarkdownTool } from '@/lib/markdown-tools';

const LEVELS = [1, 2, 3] as const;

function Tool({
    icon: Icon,
    label,
    keys,
    active,
    disabled,
    onClick,
}: {
    icon: LucideIcon;
    label: string;
    /** Phím tắt, hiện trong gợi ý */
    keys?: string;
    active?: boolean;
    disabled?: boolean;
    onClick: () => void;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <button
                    type="button"
                    className="editor__tool"
                    aria-label={label}
                    aria-pressed={active}
                    disabled={disabled}
                    // giữ vùng chữ đang chọn trong ô soạn thảo
                    onMouseDown={(e) => e.preventDefault()}
                    onClick={onClick}
                >
                    <Icon aria-hidden="true" />
                </button>
            </TooltipTrigger>
            <TooltipContent>
                {keys ? `${label} (${keyText(keys)})` : label}
            </TooltipContent>
        </Tooltip>
    );
}

/** Địa chỉ gõ thiếu https:// thì thêm vào; chỉ nhận trang web và email */
function normalizeUrl(url: string): string | null {
    const text = url.trim();
    const full = /^[a-z][a-z\d+.-]*:/i.test(text) ? text : `https://${text}`;

    return text !== '' && /^(https?:\/\/\S+|mailto:\S+)$/i.test(full)
        ? full
        : null;
}

function LinkTool({ editor, active }: { editor: Editor; active: boolean }) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [url, setUrl] = useState('');
    const [bad, setBad] = useState(false);

    const save = () => {
        const href = normalizeUrl(url);

        if (href === null) {
            setBad(true);

            return;
        }

        const chain = editor.chain().focus().extendMarkRange('link');
        // link mà chữ hiện ra là địa chỉ: đổi địa chỉ thì chữ đổi theo, không để hai bên khác nhau
        const { from, to } = active
            ? (getMarkRange(
                  editor.state.selection.$from,
                  editor.schema.marks.link,
              ) ?? editor.state.selection)
            : editor.state.selection;
        const isUrl = /^(?:https?:\/\/|www\.)\S+$/i.test(
            editor.state.doc.textBetween(from, to),
        );

        if (isUrl || (editor.state.selection.empty && !active)) {
            chain
                .insertContent({
                    type: 'text',
                    text: href,
                    marks: [{ type: 'link', attrs: { href } }],
                })
                .run();
        } else {
            chain.setLink({ href }).run();
        }

        setOpen(false);
    };

    return (
        <PopoverPrimitive.Root
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    setUrl(
                        (editor.getAttributes('link').href as
                            | string
                            | undefined) ?? '',
                    );
                    setBad(false);
                }

                setOpen(next);
            }}
        >
            <Tooltip>
                <TooltipTrigger asChild>
                    <PopoverPrimitive.Trigger asChild>
                        <button
                            type="button"
                            className="editor__tool"
                            aria-label={t('editor.link')}
                            aria-pressed={active}
                        >
                            <Link aria-hidden="true" />
                        </button>
                    </PopoverPrimitive.Trigger>
                </TooltipTrigger>
                <TooltipContent>{t('editor.link')}</TooltipContent>
            </Tooltip>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    align="start"
                    sideOffset={6}
                    collisionPadding={8}
                    aria-label={t('editor.link')}
                    className="popover editor__link"
                    style={{ position: 'static' }}
                    onCloseAutoFocus={returnFocusForKeyboard}
                >
                    <Input
                        autoFocus
                        type="text"
                        inputMode="url"
                        aria-label={t('editor.link_url')}
                        aria-invalid={bad || undefined}
                        placeholder="https://"
                        value={url}
                        onChange={(e) => {
                            setUrl(e.target.value);
                            setBad(false);
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                save();
                            }
                        }}
                    />
                    {bad && (
                        <p role="alert" className="text-[var(--fail)]">
                            {t('editor.link_bad')}
                        </p>
                    )}
                    <div className="flex justify-end gap-2">
                        {active && (
                            <Button
                                variant="ghost-danger"
                                size="sm"
                                onClick={() => {
                                    editor
                                        .chain()
                                        .focus()
                                        .extendMarkRange('link')
                                        .unsetLink()
                                        .run();
                                    setOpen(false);
                                }}
                            >
                                {t('editor.link_remove')}
                            </Button>
                        )}
                        <Button size="sm" onClick={save}>
                            {t('common.save')}
                        </Button>
                    </div>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}

const RAW_TOOLS: {
    tool: MarkdownTool;
    icon: LucideIcon;
    keys?: string;
    /** Không có ở bản gọn */
    full?: boolean;
    /** Vạch ngăn đứng trước nút */
    sep?: boolean;
}[] = [
    { tool: 'bold', icon: Bold, keys: 'Ctrl+B' },
    { tool: 'italic', icon: Italic, keys: 'Ctrl+I' },
    { tool: 'strike', icon: Strikethrough },
    { tool: 'code', icon: Code, keys: 'Ctrl+E' },
    { tool: 'link', icon: Link },
    { tool: 'bullet', icon: List, sep: true },
    { tool: 'ordered', icon: ListOrdered },
    { tool: 'task', icon: ListTodo, full: true },
    { tool: 'quote', icon: Quote, full: true, sep: true },
    { tool: 'block', icon: SquareCode, full: true },
    { tool: 'table', icon: Table, full: true },
    { tool: 'rule', icon: Minus, full: true },
];

/** Các nút khi gõ thẳng Markdown: chèn cú pháp vào ô chữ có id này */
function RawTools({ id, basic }: { id: string; basic: boolean }) {
    const t = useT();
    const withField = (act: (el: HTMLTextAreaElement) => void) => {
        const el = document.getElementById(id);

        if (el instanceof HTMLTextAreaElement) {
            act(el);
        }
    };
    const apply = (tool: MarkdownTool) =>
        withField((el) => applyMarkdownTool(el, tool));
    // trình duyệt tự giữ lịch sử gõ của ô chữ
    const history = (command: 'undo' | 'redo') =>
        withField((el) => {
            el.focus();
            document.execCommand(command);
        });

    return (
        <>
            {!basic && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button
                            type="button"
                            className="editor__tool editor__tool--text"
                        >
                            {t('editor.text')}
                            <ChevronDown aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="start"
                        // con trỏ về ô chữ, không về nút
                        onCloseAutoFocus={(e) => {
                            e.preventDefault();
                            withField((el) => el.focus());
                        }}
                    >
                        {(['text', 'h1', 'h2', 'h3'] as const).map((tool) => (
                            <DropdownMenuItem
                                key={tool}
                                className={
                                    tool === 'text' ? undefined : `md__${tool}`
                                }
                                onSelect={() => apply(tool)}
                            >
                                {t(`editor.${tool}`)}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
            {!basic && <span className="editor__sep" />}
            {RAW_TOOLS.filter((x) => !basic || !x.full).map((x) => (
                <Fragment key={x.tool}>
                    {x.sep && <span className="editor__sep" />}
                    <Tool
                        icon={x.icon}
                        label={t(`editor.${x.tool}`)}
                        keys={x.keys}
                        onClick={() => apply(x.tool)}
                    />
                </Fragment>
            ))}
            <span className="editor__sep" />
            <Tool
                icon={Undo2}
                label={t('editor.undo')}
                keys="Ctrl+Z"
                onClick={() => history('undo')}
            />
            <Tool
                icon={Redo2}
                label={t('editor.redo')}
                keys="Ctrl+Y"
                onClick={() => history('redo')}
            />
        </>
    );
}

/** Thanh công cụ của trình soạn thảo. raw: đang gõ thẳng Markdown trong ô chữ có id này, các nút chèn cú pháp vào đó. */
export default function EditorToolbar({
    id,
    editor,
    basic = false,
    raw,
    onRaw,
}: {
    /** id của ô soạn thảo */
    id: string;
    editor: Editor | null;
    basic?: boolean;
    raw: boolean;
    onRaw: () => void;
}) {
    const t = useT();
    const on = useEditorState({
        editor,
        selector: ({ editor: e }) =>
            e && {
                level: LEVELS.find((level) => e.isActive('heading', { level })),
                bold: e.isActive('bold'),
                italic: e.isActive('italic'),
                strike: e.isActive('strike'),
                code: e.isActive('code'),
                link: e.isActive('link'),
                bullet: e.isActive('bulletList'),
                ordered: e.isActive('orderedList'),
                task: e.isActive('taskList'),
                quote: e.isActive('blockquote'),
                block: e.isActive('codeBlock'),
                table: e.isActive('table'),
                undo: e.can().undo(),
                redo: e.can().redo(),
            },
    });

    /** Mũi tên trái / phải đi giữa các nút, đúng kiểu role=toolbar */
    const onKeyDown = (e: KeyboardEvent<HTMLElement>) => {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') {
            return;
        }

        const tools = [
            ...e.currentTarget.querySelectorAll<HTMLElement>(
                'button:not(:disabled)',
            ),
        ];
        const at = tools.indexOf(document.activeElement as HTMLElement);
        const next = tools[at + (e.key === 'ArrowRight' ? 1 : -1)];

        if (at >= 0 && next) {
            e.preventDefault();
            next.focus();
        }
    };

    return (
        <div
            className="editor__bar"
            role="toolbar"
            aria-label={t('editor.toolbar')}
            onKeyDown={onKeyDown}
        >
            {raw && <RawTools id={id} basic={basic} />}
            {!raw && editor && on && (
                <>
                    {!basic && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    className="editor__tool editor__tool--text"
                                >
                                    {t(
                                        on.level
                                            ? `editor.h${on.level}`
                                            : 'editor.text',
                                    )}
                                    <ChevronDown aria-hidden="true" />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start">
                                <DropdownMenuItem
                                    onSelect={() =>
                                        editor
                                            .chain()
                                            .focus()
                                            .setParagraph()
                                            .run()
                                    }
                                >
                                    {t('editor.text')}
                                </DropdownMenuItem>
                                {LEVELS.map((level) => (
                                    <DropdownMenuItem
                                        key={level}
                                        className={`md__h${level}`}
                                        onSelect={() =>
                                            editor
                                                .chain()
                                                .focus()
                                                .setHeading({ level })
                                                .run()
                                        }
                                    >
                                        {t(`editor.h${level}`)}
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    {!basic && <span className="editor__sep" />}
                    <Tool
                        icon={Bold}
                        label={t('editor.bold')}
                        keys="Ctrl+B"
                        active={on.bold}
                        onClick={() =>
                            editor.chain().focus().toggleBold().run()
                        }
                    />
                    <Tool
                        icon={Italic}
                        label={t('editor.italic')}
                        keys="Ctrl+I"
                        active={on.italic}
                        onClick={() =>
                            editor.chain().focus().toggleItalic().run()
                        }
                    />
                    <Tool
                        icon={Strikethrough}
                        label={t('editor.strike')}
                        active={on.strike}
                        onClick={() =>
                            editor.chain().focus().toggleStrike().run()
                        }
                    />
                    <Tool
                        icon={Code}
                        label={t('editor.code')}
                        keys="Ctrl+E"
                        active={on.code}
                        onClick={() =>
                            editor.chain().focus().toggleCode().run()
                        }
                    />
                    <LinkTool editor={editor} active={on.link} />
                    <span className="editor__sep" />
                    <Tool
                        icon={List}
                        label={t('editor.bullet')}
                        active={on.bullet}
                        onClick={() =>
                            editor.chain().focus().toggleBulletList().run()
                        }
                    />
                    <Tool
                        icon={ListOrdered}
                        label={t('editor.ordered')}
                        active={on.ordered}
                        onClick={() =>
                            editor.chain().focus().toggleOrderedList().run()
                        }
                    />
                    {!basic && (
                        <>
                            <Tool
                                icon={ListTodo}
                                label={t('editor.task')}
                                active={on.task}
                                onClick={() =>
                                    editor
                                        .chain()
                                        .focus()
                                        .toggleTaskList()
                                        .run()
                                }
                            />
                            <span className="editor__sep" />
                            <Tool
                                icon={Quote}
                                label={t('editor.quote')}
                                active={on.quote}
                                onClick={() =>
                                    editor
                                        .chain()
                                        .focus()
                                        .toggleBlockquote()
                                        .run()
                                }
                            />
                            <Tool
                                icon={SquareCode}
                                label={t('editor.block')}
                                active={on.block}
                                onClick={() =>
                                    editor
                                        .chain()
                                        .focus()
                                        .toggleCodeBlock()
                                        .run()
                                }
                            />
                            <Tool
                                icon={Table}
                                label={t('editor.table')}
                                active={on.table}
                                disabled={on.table}
                                onClick={() =>
                                    editor
                                        .chain()
                                        .focus()
                                        .insertTable({
                                            rows: 3,
                                            cols: 3,
                                            withHeaderRow: true,
                                        })
                                        .run()
                                }
                            />
                            <Tool
                                icon={Minus}
                                label={t('editor.rule')}
                                onClick={() =>
                                    editor
                                        .chain()
                                        .focus()
                                        .setHorizontalRule()
                                        .run()
                                }
                            />
                        </>
                    )}
                    <span className="editor__sep" />
                    <Tool
                        icon={Undo2}
                        label={t('editor.undo')}
                        keys="Ctrl+Z"
                        disabled={!on.undo}
                        onClick={() => editor.chain().focus().undo().run()}
                    />
                    <Tool
                        icon={Redo2}
                        label={t('editor.redo')}
                        keys="Ctrl+Y"
                        disabled={!on.redo}
                        onClick={() => editor.chain().focus().redo().run()}
                    />
                </>
            )}
            <button
                type="button"
                className="editor__tool editor__tool--text ml-auto"
                aria-pressed={raw}
                data-test="editor-raw"
                onClick={onRaw}
            >
                <FileCode2 aria-hidden="true" />
                Markdown
            </button>
            {!raw && editor && on?.table && (
                <div className="editor__table">
                    {(
                        [
                            ['row_add', BetweenHorizontalStart, 'addRowAfter'],
                            [
                                'column_add',
                                BetweenVerticalStart,
                                'addColumnAfter',
                            ],
                            ['row_delete', Rows3, 'deleteRow'],
                            ['column_delete', Columns3, 'deleteColumn'],
                            ['table_delete', Trash2, 'deleteTable'],
                        ] as const
                    ).map(([key, Icon, command]) => (
                        <button
                            key={key}
                            type="button"
                            className={`editor__tool editor__tool--text ${key.endsWith('delete') ? 'is-danger' : ''}`}
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={() =>
                                editor.chain().focus()[command]().run()
                            }
                        >
                            <Icon aria-hidden="true" />
                            {t(`editor.${key}`)}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
