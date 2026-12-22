import { router } from '@inertiajs/react';
import { Images } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import { AttachmentList, FileButton } from '@/components/tickets/attachments';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { uploadInChunks } from '@/lib/upload';
import type { ResultRow } from '@/types/run';
import type { TicketAttachment } from '@/types/ticket';

type Upload = { name: string; ratio: number; error?: string };

const evidenceUrl = (project: string, run: number, result: number) =>
    `/projects/${project}/runs/${project}-R${run}/results/${result}/evidence`;

function UploadProgress({ items }: { items: Upload[] }) {
    return items.length === 0 ? null : (
        <ul className="upload-list" aria-live="polite">
            {items.map((u, i) => (
                <li key={`${u.name}-${i}`} className="grid gap-1">
                    <span className="flex items-center gap-2 break-all">
                        {!u.error && u.ratio < 1 && <Spinner />}
                        {u.name}
                    </span>
                    {u.error ? (
                        <InputError message={u.error} />
                    ) : (
                        <span className="progress">
                            <span
                                className="p"
                                style={{ width: `${u.ratio * 100}%` }}
                            />
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}

/** Tải lần lượt từng file; mỗi file báo tiến độ riêng, file hỏng không chặn file sau */
function useUploads(onDone: () => void) {
    const [items, setItems] = useState<Upload[]>([]);
    const [busy, setBusy] = useState(false);

    const send = async (files: { file: File; url: string }[]) => {
        if (files.length === 0) {
            return;
        }

        setBusy(true);
        setItems(files.map(({ file }) => ({ name: file.name, ratio: 0 })));
        const patch = (i: number, next: Partial<Upload>) =>
            setItems((list) =>
                list.map((u, n) => (n === i ? { ...u, ...next } : u)),
            );

        for (const [i, { file, url }] of files.entries()) {
            const error = await uploadInChunks(url, file, (ratio) =>
                patch(i, { ratio }),
            ).catch((e: Error) => e.message);

            if (error !== null) {
                patch(i, { error });
            }
        }

        setBusy(false);
        setItems((list) => list.filter((u) => u.error));
        onDone();
    };

    return { items, busy, send };
}

/** Evidence của một kết quả: chọn file, hoặc dán ảnh chụp màn hình bằng Ctrl+V */
export default function Evidence({
    project,
    run,
    result,
    items,
    canUpload,
}: {
    project: string;
    run: number;
    result: number;
    items: TicketAttachment[];
    canUpload: boolean;
}) {
    const t = useT();
    const url = evidenceUrl(project, run, result);
    const uploads = useUploads(() => router.reload({ only: ['item'] }));
    const latest = useRef(uploads.send);

    useEffect(() => {
        latest.current = uploads.send;
    });
    useEffect(() => {
        if (!canUpload) {
            return;
        }

        const paste = (e: ClipboardEvent) => {
            const files = [...(e.clipboardData?.files ?? [])];

            // đang mở hộp thoại (tạo bug) thì không nhận
            if (files.length && !document.querySelector('[role=dialog]')) {
                e.preventDefault();
                void latest.current(files.map((file) => ({ file, url })));
            }
        };

        document.addEventListener('paste', paste);

        return () => document.removeEventListener('paste', paste);
    }, [canUpload, url]);

    return (
        <section className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-base font-semibold text-[var(--muted)]">
                    {t('runs.evidence', { count: items.length })}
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
            {canUpload && items.length === 0 && uploads.items.length === 0 && (
                <p className="muted">{t('runs.evidence_help')}</p>
            )}
            <UploadProgress items={uploads.items} />
            <AttachmentList project={project} items={items} />
        </section>
    );
}

/** "CRM_LOGIN_TC_016_email.png", "TC_016-a.mp4" → số 16 */
const caseNumber = (name: string) => {
    const m = /(?:^|[_-])TC_(\d+)/i.exec(name);

    return m ? Number(m[1]) : null;
};

/**
 * Tải cả thư mục evidence/, video/ của repo skills: ghép file vào test case theo số TC trong tên file.
 * Tên có đủ mã (CRM_LOGIN_TC_016) thì so cả mã; chỉ có TC_016 thì so số, và số đó phải là duy nhất trong lần chạy.
 */
export function matchEvidence(
    files: File[],
    results: Pick<ResultRow, 'id' | 'key'>[],
): { matched: { file: File; result: number }[]; unmatched: string[] } {
    const matched: { file: File; result: number }[] = [];
    const unmatched: string[] = [];

    for (const file of files) {
        const full = /[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+/.exec(
            file.name,
        )?.[0];
        const no = caseNumber(file.name);
        const found = results.filter((r) =>
            full ? r.key === full : no !== null && caseNumber(r.key) === no,
        );

        if (found.length === 1) {
            matched.push({ file, result: found[0].id });
        } else {
            unmatched.push(file.name);
        }
    }

    return { matched, unmatched };
}

export function BulkEvidence({
    project,
    run,
    results,
}: {
    project: string;
    run: number;
    results: ResultRow[];
}) {
    const t = useT();
    const [skipped, setSkipped] = useState<string[]>([]);
    const [sent, setSent] = useState<number | null>(null);
    const uploads = useUploads(() => router.reload({ only: ['item'] }));

    return (
        <Dialog
            onOpenChange={() => {
                setSkipped([]);
                setSent(null);
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" data-test="bulk-evidence">
                    <Images />
                    {t('runs.bulk_evidence')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto">
                <DialogTitle>{t('runs.bulk_evidence')}</DialogTitle>
                <DialogDescription>
                    <CodeText text={t('runs.bulk_evidence_help')} />
                </DialogDescription>
                <div className="justify-self-start">
                    <FileButton
                        busy={uploads.busy}
                        onFiles={(files) => {
                            const { matched, unmatched } = matchEvidence(
                                files,
                                results,
                            );
                            setSkipped(unmatched);
                            setSent(null);
                            void uploads
                                .send(
                                    matched.map(({ file, result }) => ({
                                        file,
                                        url: evidenceUrl(project, run, result),
                                    })),
                                )
                                .then(() => setSent(matched.length));
                        }}
                    />
                </div>
                <UploadProgress items={uploads.items} />
                {sent !== null && (
                    <p role="status">
                        {t('runs.bulk_sent', {
                            count: sent - uploads.items.length,
                        })}
                    </p>
                )}
                {skipped.length > 0 && (
                    <div className="callout callout-amber">
                        <span className="grid gap-1 [overflow-wrap:anywhere]">
                            <strong>
                                {t('runs.bulk_skipped', {
                                    count: skipped.length,
                                })}
                            </strong>
                            {skipped.slice(0, 20).map((name) => (
                                <span key={name}>{name}</span>
                            ))}
                        </span>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
