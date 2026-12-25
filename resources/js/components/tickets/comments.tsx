import { router, useForm } from '@inertiajs/react';
import { Bot, ChevronsUp, Pencil, Reply, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import RichText from '@/components/editor/rich-text';
import Markdown from '@/components/markdown';
import {
    AttachmentList,
    FileButton,
    FileErrors,
    PendingFiles,
} from '@/components/tickets/attachments';
import { PersonLabel } from '@/components/tickets/pills';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import UploadProgress from '@/components/upload-progress';
import { useStash } from '@/hooks/use-uploads';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type {
    Member,
    TicketComment,
    TicketComments as CommentList,
} from '@/types/ticket';

/** images: ảnh dán ngay trong nội dung, src là địa chỉ xem tạm (blob:) tới khi gửi */
type Draft = {
    body: string;
    mentions: number[];
    files: File[];
    images: { file: File; src: string }[];
};

/** Ô viết hoặc sửa comment. Ctrl+Enter gửi. */
function CommentForm({
    url,
    method,
    initial,
    members,
    onDone,
    parentId,
    label,
}: {
    url: string;
    method: 'post' | 'patch';
    initial: string;
    members: Member[];
    onDone?: () => void;
    /** Trả lời comment này */
    parentId?: number;
    /** Nhãn ô soạn, khi khác "Viết comment" / "Sửa comment" */
    label?: string;
}) {
    const t = useT();
    const form = useForm<Draft>({
        body: initial,
        mentions: [],
        files: [],
        images: [],
    });
    const uploads = useStash(url.split('/')[2]); // /projects/<mã dự án>/…
    const busy = form.processing || uploads.busy;
    const errors = form.errors as Record<string, string | undefined>;
    const editing = method === 'patch';
    const id = editing
        ? `edit-comment-${url.split('/').at(-1)}`
        : parentId
          ? `reply-${parentId}`
          : 'new-comment';
    const empty = form.data.body.trim() === '' && form.data.files.length === 0;

    const submit = async (accept = false) => {
        if (empty || form.processing || uploads.busy) {
            return;
        }

        // ảnh còn trong nội dung gửi kèm như file; Markdown trỏ tới file theo thứ tự (InlineImages ở máy chủ)
        const { files, images } = form.data;
        const used = images.filter((image) =>
            form.data.body.includes(image.src),
        );
        const ids = await uploads.stash([
            ...files,
            ...used.map((image) => image.file),
        ]);

        if (ids === null) {
            return;
        }

        form.transform(({ body, mentions }) => {
            const linked = used.reduce(
                (text, image, i) =>
                    text
                        .split(`(${image.src})`)
                        .join(`(attachment-file:${files.length + i})`),
                body,
            );

            return {
                mentions,
                ...(parentId ? { parent_id: parentId } : {}),
                body: linked,
                ...(ids.length ? { uploads: ids } : {}),
                ...(accept ? { accept_secret: true } : {}),
            };
        });
        form[method](url, {
            preserveScroll: true,
            onSuccess: () => {
                form.data.images.forEach((image) =>
                    URL.revokeObjectURL(image.src),
                );
                form.reset();
                onDone?.();
            },
        });
    };

    return (
        <form
            noValidate
            className="grid gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                void submit();
            }}
            onKeyDown={(e) => {
                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                    e.preventDefault();
                    void submit();
                }
            }}
        >
            <RichText
                id={id}
                label={
                    label ??
                    t(
                        editing
                            ? 'tickets.edit_comment'
                            : 'tickets.write_comment',
                    )
                }
                autoFocus={!!parentId}
                rows={3}
                maxLength={20000}
                members={members}
                value={form.data.body}
                placeholder={t('tickets.comment_placeholder')}
                error={errors.body}
                onChange={(body) => form.setData('body', body)}
                onMention={(member) =>
                    form.setData((data) => ({
                        ...data,
                        mentions: [...data.mentions, member],
                    }))
                }
                // dán ảnh chụp màn hình: ảnh nằm ngay trong nội dung; file khác thành đính kèm
                onImage={
                    editing
                        ? undefined
                        : (file) => {
                              const src = URL.createObjectURL(file);
                              form.setData((data) => ({
                                  ...data,
                                  images: [...data.images, { file, src }],
                              }));

                              return src;
                          }
                }
                onFiles={
                    editing
                        ? undefined
                        : (files) =>
                              form.setData((data) => ({
                                  ...data,
                                  files: [...data.files, ...files],
                              }))
                }
            />
            <PendingFiles
                files={form.data.files}
                onRemove={(i) =>
                    form.setData(
                        'files',
                        form.data.files.filter((_, n) => n !== i),
                    )
                }
            />
            <UploadProgress items={uploads.items} />
            <FileErrors errors={form.errors as Record<string, string>} />
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => void submit(true)}
            />
            <div className="form-actions">
                {!editing && (
                    <span className="mr-auto">
                        <FileButton
                            disabled={busy}
                            onFiles={(files) =>
                                form.setData('files', [
                                    ...form.data.files,
                                    ...files,
                                ])
                            }
                        />
                    </span>
                )}
                {onDone && (
                    <Button
                        type="button"
                        variant="neutral"
                        size="sm"
                        onClick={onDone}
                    >
                        {t('common.cancel')}
                    </Button>
                )}
                <Button
                    size="sm"
                    disabled={busy || empty}
                    data-test="send-comment"
                >
                    {busy && <Spinner />}
                    {t(editing ? 'common.save' : 'tickets.send')}
                </Button>
            </div>
        </form>
    );
}

function Comment({
    project,
    comment,
    members,
    onReply,
}: {
    project: string;
    comment: TicketComment;
    members: Member[];
    /** Có thì hiện nút Trả lời khi rê chuột vào comment */
    onReply?: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [editing, setEditing] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const url = `/projects/${project}/comments/${comment.id}`;

    return (
        <article id={`comment-${comment.id}`} className="comment">
            <div className="comment__head">
                <strong className="font-semibold">
                    <PersonLabel person={comment.author} />
                </strong>
                {comment.source !== 'web' && (
                    <span className="pill pill-no-dot pill-indigo">
                        <Bot className="size-4 shrink-0" aria-hidden="true" />
                        {comment.agent ?? 'AI'}
                    </span>
                )}
                <time
                    className="text-[var(--muted)]"
                    dateTime={comment.created_at ?? undefined}
                >
                    {formatDateTime(comment.created_at, locale)}
                </time>
                {comment.edited_at && (
                    <span className="text-[var(--muted)]">
                        {t('tickets.edited')}
                    </span>
                )}
                {!editing &&
                    (comment.can_edit || comment.can_delete || onReply) && (
                        <span className="comment__actions ml-auto flex gap-1">
                            {onReply && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="comment__reply"
                                    data-test="reply-comment"
                                    onClick={onReply}
                                >
                                    <Reply />
                                    {t('tickets.reply')}
                                </Button>
                            )}
                            {comment.can_edit && (
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={t('tickets.edit_comment')}
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil />
                                </Button>
                            )}
                            {comment.can_delete && (
                                <Button
                                    variant="ghost-danger"
                                    size="icon-sm"
                                    aria-label={t('tickets.delete_comment')}
                                    onClick={() => setDeleting(true)}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </span>
                    )}
            </div>
            {editing ? (
                <CommentForm
                    url={url}
                    method="patch"
                    initial={comment.body ?? ''}
                    members={members}
                    onDone={() => setEditing(false)}
                />
            ) : (
                comment.body && (
                    <Markdown
                        text={comment.body}
                        mentions={members.map((m) => m.name)}
                    />
                )
            )}
            <AttachmentList project={project} items={comment.attachments} />
            {deleting && (
                <ConfirmDialog
                    title={t('tickets.delete_comment')}
                    description={t('tickets.delete_comment_help')}
                    confirm={t('common.delete')}
                    onClose={() => setDeleting(false)}
                    onConfirm={() =>
                        router.delete(url, {
                            preserveScroll: true,
                            onFinish: () => setDeleting(false),
                        })
                    }
                />
            )}
        </article>
    );
}

/** Một luồng: comment cha, các trả lời thụt vào bên dưới, ô trả lời khi đang mở */
function Thread({
    project,
    number,
    root,
    replies,
    members,
    canComment,
}: {
    project: string;
    number: number;
    root: TicketComment;
    replies: TicketComment[];
    members: Member[];
    canComment: boolean;
}) {
    const t = useT();
    const [replying, setReplying] = useState(false);
    const reply = canComment ? () => setReplying(true) : undefined;

    return (
        <li className="thread">
            <Comment
                project={project}
                comment={root}
                members={members}
                onReply={reply}
            />
            {(replies.length > 0 || replying) && (
                <div className="thread__replies">
                    {replies.length > 0 && (
                        <ol className="grid gap-3">
                            {replies.map((c) => (
                                <li key={c.id}>
                                    <Comment
                                        project={project}
                                        comment={c}
                                        members={members}
                                        // chỉ hai cấp: trả lời một trả lời vẫn nằm trong luồng này
                                        onReply={reply}
                                    />
                                </li>
                            ))}
                        </ol>
                    )}
                    {replying && (
                        <CommentForm
                            url={`/projects/${project}/ticket/${project}-${number}/comments`}
                            method="post"
                            initial=""
                            members={members}
                            parentId={root.id}
                            label={t('tickets.reply_to', {
                                name: root.author?.name ?? 'AI',
                            })}
                            onDone={() => setReplying(false)}
                        />
                    )}
                </div>
            )}
        </li>
    );
}

export default function TicketComments({
    project,
    number,
    comments,
    members,
    canComment,
}: {
    project: string;
    number: number;
    comments: CommentList;
    members: Member[];
    canComment: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const [loading, setLoading] = useState(false);
    const roots = comments.items.filter((c) => c.parent_id === null);

    // mở từ thông báo: đưa mắt tới đúng comment; từ thẻ Kanban (#comments): tới đầu phần comment
    useEffect(() => {
        if (window.location.hash.startsWith('#comment-')) {
            document
                .getElementById(window.location.hash.slice(1))
                ?.scrollIntoView({ block: 'center' });
        } else if (window.location.hash === '#comments') {
            document.getElementById('comments')?.scrollIntoView();
        }
    }, []);

    return (
        <div className="grid gap-5">
            {comments.hidden > 0 && (
                <Button
                    variant="outline"
                    size="sm"
                    className="justify-self-start"
                    disabled={loading}
                    data-test="more-comments"
                    onClick={() =>
                        router.reload({
                            only: ['comments'],
                            data: { comments: 'all' },
                            onStart: () => setLoading(true),
                            onFinish: () => setLoading(false),
                        })
                    }
                >
                    {loading ? <Spinner /> : <ChevronsUp />}
                    {t('tickets.more_comments', {
                        count: formatNumber(comments.hidden, locale),
                    })}
                </Button>
            )}
            {roots.length === 0 ? (
                <p className="muted">{t('tickets.no_comments')}</p>
            ) : (
                <ol className="grid gap-4" data-test="comments">
                    {roots.map((c) => (
                        <Thread
                            key={c.id}
                            project={project}
                            number={number}
                            root={c}
                            replies={comments.items.filter(
                                (r) => r.parent_id === c.id,
                            )}
                            members={members}
                            canComment={canComment}
                        />
                    ))}
                </ol>
            )}
            {canComment && (
                <CommentForm
                    url={`/projects/${project}/ticket/${project}-${number}/comments`}
                    method="post"
                    initial=""
                    members={members}
                />
            )}
        </div>
    );
}
