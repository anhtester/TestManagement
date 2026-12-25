import { router, useForm } from '@inertiajs/react';
import { Link2, Plus, RefreshCw, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import ExternalLink from '@/components/external-link';
import InputError from '@/components/input-error';
import { TRACKER_NAMES, TrackerLogo } from '@/components/service-meta';
import type { TrackerName } from '@/components/service-meta';
import Block from '@/components/tickets/block';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

export type TrackerRef = { provider: TrackerName; target: string };

export type ExternalIssue = {
    id: number;
    provider: TrackerName;
    key: string;
    url: string;
    origin: 'pushed' | 'imported' | 'linked';
    status: string | null;
    group: 'todo' | 'doing' | 'done' | null;
    /** mã lỗi của lần đồng bộ gần nhất, chữ ở integrations.error.* */
    error: string | null;
    active: boolean;
    synced_at: string | null;
};

const GROUP_PILL = {
    todo: '',
    doing: 'pill-blue',
    done: 'pill-green',
} as const;

/** Issue tương ứng ở Jira, GitLab, GitHub: tạo mới, nối issue có sẵn, đồng bộ lại, gỡ. Dự án chưa nối nơi nào thì ẩn. */
export default function ExternalIssues({
    url,
    issues,
    trackers,
    canEdit,
}: {
    url: string;
    issues: ExternalIssue[];
    trackers: TrackerRef[];
    canEdit: boolean;
}) {
    const t = useT();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const [linking, setLinking] = useState<TrackerRef | null>(null);
    const [removing, setRemoving] = useState<ExternalIssue | null>(null);
    const free = trackers.filter(
        (tracker) => !issues.some((i) => i.provider === tracker.provider),
    );
    const post = (path: string, data = {}) =>
        router.post(path, data, {
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
                setError(undefined);
            },
            onError: (e) => setError(Object.values(e)[0]),
            onFinish: () => setBusy(false),
        });

    if (issues.length === 0 && free.length === 0) {
        return null;
    }

    return (
        <div data-tour="ticket-issues" data-test="external-issues">
            <Block title={t('integrations.ticket.title')}>
                <InputError message={error} />
                {issues.length > 0 && (
                    <ul className="grid gap-3">
                        {issues.map((issue) => (
                            <li
                                key={issue.id}
                                className="flex flex-wrap items-center gap-x-3 gap-y-2"
                            >
                                <TrackerLogo name={issue.provider} />
                                <span className="font-semibold [overflow-wrap:anywhere]">
                                    <ExternalLink href={issue.url}>
                                        {TRACKER_NAMES[issue.provider]}{' '}
                                        {issue.key}
                                    </ExternalLink>
                                </span>
                                {issue.status && (
                                    <span
                                        className={`pill ${GROUP_PILL[issue.group ?? 'todo']}`}
                                    >
                                        {issue.status}
                                    </span>
                                )}
                                {!issue.active && (
                                    <span className="muted">
                                        {t('integrations.ticket.paused')}
                                    </span>
                                )}
                                {canEdit && (
                                    <span className="ml-auto flex gap-1">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            disabled={busy}
                                            data-test="issue-sync"
                                            onClick={() =>
                                                post(`${url}/${issue.id}/sync`)
                                            }
                                        >
                                            {busy ? <Spinner /> : <RefreshCw />}
                                            {t('integrations.ticket.retry')}
                                        </Button>
                                        <Button
                                            variant="ghost-danger"
                                            size="icon-sm"
                                            aria-label={t(
                                                'integrations.ticket.unlink',
                                            )}
                                            data-tip={t(
                                                'integrations.ticket.unlink',
                                            )}
                                            data-test="issue-unlink"
                                            onClick={() => setRemoving(issue)}
                                        >
                                            <X />
                                        </Button>
                                    </span>
                                )}
                                {issue.error && (
                                    <p
                                        className="callout callout-amber basis-full"
                                        role="alert"
                                    >
                                        <TriangleAlert
                                            className="i"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            <CodeText
                                                text={t(
                                                    `integrations.error.${issue.error}`,
                                                    {
                                                        name: TRACKER_NAMES[
                                                            issue.provider
                                                        ],
                                                    },
                                                )}
                                            />
                                        </span>
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {canEdit && free.length > 0 && (
                    <div className="grid gap-2">
                        {free.map((tracker) => (
                            <div
                                key={tracker.provider}
                                className="flex flex-wrap items-center gap-2"
                            >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={busy}
                                    data-test={`issue-create-${tracker.provider}`}
                                    onClick={() =>
                                        post(url, {
                                            provider: tracker.provider,
                                        })
                                    }
                                >
                                    {busy ? <Spinner /> : <Plus />}
                                    {t('integrations.ticket.create', {
                                        name: TRACKER_NAMES[tracker.provider],
                                    })}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    disabled={busy}
                                    data-test={`issue-link-${tracker.provider}`}
                                    onClick={() => setLinking(tracker)}
                                >
                                    <Link2 />
                                    {t('integrations.ticket.link')}
                                </Button>
                                <span className="muted [overflow-wrap:anywhere]">
                                    {tracker.target}
                                </span>
                            </div>
                        ))}
                    </div>
                )}
            </Block>
            {linking && (
                <LinkDialog
                    url={url}
                    tracker={linking}
                    onClose={() => setLinking(null)}
                />
            )}
            {removing && (
                <ConfirmDialog
                    title={t('integrations.ticket.unlink')}
                    description={t('integrations.ticket.unlink_text', {
                        key: removing.key,
                    })}
                    confirm={t('integrations.ticket.unlink')}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(`${url}/${removing.id}`, {
                            preserveScroll: true,
                            onFinish: () => setRemoving(null),
                        })
                    }
                />
            )}
        </div>
    );
}

/** Nối với issue có sẵn: dán mã hoặc địa chỉ */
function LinkDialog({
    url,
    tracker,
    onClose,
}: {
    url: string;
    tracker: TrackerRef;
    onClose: () => void;
}) {
    const t = useT();
    const form = useForm({ provider: tracker.provider, reference: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>
                    {t('integrations.ticket.link')} ·{' '}
                    {TRACKER_NAMES[tracker.provider]}
                </DialogTitle>
                <DialogDescription>
                    {t('integrations.ticket.link_text')}
                </DialogDescription>
                <form noValidate onSubmit={submit} className="grid gap-5">
                    <div className="field">
                        <Label htmlFor="issue-reference">
                            {t('integrations.ticket.reference')}
                        </Label>
                        <Input
                            id="issue-reference"
                            required
                            value={form.data.reference}
                            placeholder={
                                tracker.provider === 'jira'
                                    ? `${tracker.target}-12`
                                    : '#12'
                            }
                            autoComplete="off"
                            autoFocus
                            aria-invalid={errors.reference ? true : undefined}
                            onChange={(e) =>
                                form.setData('reference', e.target.value)
                            }
                        />
                        <InputError
                            message={errors.reference ?? errors.issue}
                        />
                    </div>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={onClose}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                form.processing || !form.data.reference.trim()
                            }
                            data-test="issue-link-save"
                        >
                            {form.processing ? <Spinner /> : <Link2 />}
                            {t('integrations.ticket.link')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
