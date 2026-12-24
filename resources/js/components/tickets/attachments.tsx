import { Link, router } from '@inertiajs/react';
import { Eye, FileText, Paperclip, ScanSearch, Trash2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import FilePreview from '@/components/tickets/file-preview';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import UploadProgress from '@/components/upload-progress';
import { useUploads } from '@/hooks/use-uploads';
import { useLocale, useT } from '@/lib/i18n';
import type { Locale } from '@/types/preferences';
import type { TicketAttachment } from '@/types/ticket';

export function fileSize(bytes: number, locale: Locale): string {
    const [value, unit] =
        bytes >= 1024 * 1024
            ? [bytes / 1024 / 1024, 'MB']
            : [Math.max(1, bytes / 1024), 'KB'];

    return `${value.toLocaleString(locale === 'en' ? 'en-US' : 'vi-VN', { maximumFractionDigits: unit === 'MB' ? 1 : 0 })} ${unit}`;
}

/** Bấm vào là xem ngay trong app */
const readable = (a: TicketAttachment) => a.text || a.html || a.pdf;

/** File đã đính kèm: ảnh hiện sẵn (bấm mở cỡ thật ở tab mới), video phát tại chỗ, file khác thành danh sách */
export function AttachmentList({
    project,
    items,
}: {
    project: string;
    items: TicketAttachment[];
}) {
    const t = useT();
    const locale = useLocale();
    const [removing, setRemoving] = useState<TicketAttachment | null>(null);
    const [reading, setReading] = useState<TicketAttachment | null>(null);

    if (items.length === 0) {
        return null;
    }

    const media = items.filter((a) => a.image || a.video);
    const files = items.filter((a) => !a.image && !a.video);
    const name = (a: TicketAttachment) => (
        <span className="min-w-0 [overflow-wrap:anywhere]">
            <a
                href={a.url}
                target="_blank"
                rel="noopener noreferrer"
                className="text-link"
                onClick={(e) => {
                    // giữ Ctrl, Shift… thì vẫn tải file như link thường
                    if (
                        readable(a) &&
                        !e.ctrlKey &&
                        !e.metaKey &&
                        !e.shiftKey
                    ) {
                        e.preventDefault();
                        setReading(a);
                    }
                }}
            >
                {a.name}
            </a>{' '}
            <span className="text-[var(--muted)]">
                {fileSize(a.size, locale)}
            </span>
        </span>
    );
    const remove = (a: TicketAttachment) =>
        a.can_delete ? (
            <Button
                variant="ghost-danger"
                size="icon-sm"
                aria-label={t('tickets.remove_file', { name: a.name })}
                onClick={() => setRemoving(a)}
            >
                <Trash2 />
            </Button>
        ) : null;

    return (
        <>
            {media.length > 0 && (
                <ul className="media-grid" data-test="media">
                    {media.map((a) => (
                        <li key={a.id} className="media-card">
                            {a.video ? (
                                <video
                                    src={a.url}
                                    controls
                                    preload="metadata"
                                    aria-label={a.name}
                                    className="media-card__view"
                                />
                            ) : (
                                <a
                                    href={a.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label={a.name}
                                >
                                    <img
                                        src={a.url}
                                        alt={a.name}
                                        loading="lazy"
                                        className="media-card__view"
                                    />
                                </a>
                            )}
                            <div className="media-card__foot">
                                {name(a)}
                                {remove(a)}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {files.length > 0 && (
                <ul className="upload-list">
                    {files.map((a) => (
                        <li key={a.id} className="upload-item">
                            <FileText
                                className="size-6 text-[var(--muted)]"
                                aria-hidden="true"
                            />
                            <span className="upload-item__name">
                                {name(a)}
                                {a.trace && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="mt-2 flex w-max"
                                        asChild
                                    >
                                        <Link
                                            href={a.trace}
                                            data-test="open-trace"
                                        >
                                            <ScanSearch />
                                            {t('automation.trace.open')}
                                        </Link>
                                    </Button>
                                )}
                            </span>
                            <span className="flex gap-2">
                                {readable(a) && (
                                    <Button
                                        variant="outline"
                                        size="icon-sm"
                                        data-test="read-file"
                                        data-tip={t('attachments.preview')}
                                        aria-label={`${t('attachments.preview')}: ${a.name}`}
                                        onClick={() => setReading(a)}
                                    >
                                        <Eye />
                                    </Button>
                                )}
                                {remove(a)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {reading && (
                <FilePreview
                    file={reading}
                    size={fileSize(reading.size, locale)}
                    onClose={() => setReading(null)}
                />
            )}
            {removing && (
                <ConfirmDialog
                    title={t('tickets.remove_file', { name: removing.name })}
                    description={t('tickets.remove_file_help')}
                    confirm={t('common.delete')}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(
                            `/projects/${project}/attachments/${removing.id}`,
                            {
                                preserveScroll: true,
                                onFinish: () => setRemoving(null),
                            },
                        )
                    }
                />
            )}
        </>
    );
}

/** Nút chọn file; ô file thật ẩn đi, chọn được nhiều file một lần */
export function FileButton({
    onFiles,
    disabled,
    busy = false,
}: {
    onFiles: (files: File[]) => void;
    disabled?: boolean;
    busy?: boolean;
}) {
    const t = useT();
    const input = useRef<HTMLInputElement>(null);

    return (
        <>
            <input
                ref={input}
                type="file"
                multiple
                hidden
                data-test="file-input"
                onChange={(e) => {
                    onFiles([...(e.target.files ?? [])]);
                    e.target.value = ''; // chọn lại đúng file đó vẫn được
                }}
            />
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={disabled || busy}
                onClick={() => input.current?.click()}
            >
                {busy ? <Spinner /> : <Paperclip />}
                {t('tickets.attach')}
            </Button>
        </>
    );
}

/** File đã chọn nhưng chưa gửi */
export function PendingFiles({
    files,
    onRemove,
}: {
    files: File[];
    onRemove: (index: number) => void;
}) {
    const t = useT();
    const locale = useLocale();

    return files.length === 0 ? null : (
        <ul className="upload-list">
            {files.map((file, i) => (
                <li key={`${file.name}-${i}`} className="upload-item">
                    <FileText
                        className="size-5 text-[var(--muted)]"
                        aria-hidden="true"
                    />
                    <span className="upload-item__name">
                        {file.name}{' '}
                        <span className="text-[var(--muted)]">
                            {fileSize(file.size, locale)}
                        </span>
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t('tickets.remove_file', {
                            name: file.name,
                        })}
                        onClick={() => onRemove(i)}
                    >
                        <X />
                    </Button>
                </li>
            ))}
        </ul>
    );
}

/** Lỗi của từng file (files.0, files.1…) hoặc của cả lần gửi */
export function FileErrors({ errors }: { errors: Record<string, string> }) {
    return Object.entries(errors)
        .filter(([key]) => key === 'files' || key.startsWith('files.'))
        .map(([key, message]) => <InputError key={key} message={message} />);
}

/** Đính kèm của ticket: chọn file là tải lên ngay */
export default function TicketAttachments({
    project,
    number,
    items,
    canUpload,
}: {
    project: string;
    number: number;
    items: TicketAttachment[];
    canUpload: boolean;
}) {
    const t = useT();
    const uploads = useUploads(() => router.reload());
    const url = `/projects/${project}/ticket/${project}-${number}/uploads`;

    if (items.length === 0 && !canUpload) {
        return null;
    }

    return (
        <section className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-base font-semibold text-[var(--muted)]">
                    {t('tickets.attachments', { count: items.length })}
                </h3>
                {canUpload && (
                    <FileButton
                        busy={uploads.busy}
                        onFiles={(files) =>
                            void uploads.send(
                                files.map((file) => ({ file, url })),
                            )
                        }
                    />
                )}
            </div>
            <UploadProgress items={uploads.items} />
            <AttachmentList project={project} items={items} />
        </section>
    );
}
