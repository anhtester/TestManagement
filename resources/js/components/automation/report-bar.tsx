import { Link, router } from '@inertiajs/react';
import { ChartPie, ExternalLink, FileUp, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import GuideLink from '@/components/guide-link';
import InputError from '@/components/input-error';
import { fileSize } from '@/components/tickets/attachments';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useLocale, useT } from '@/lib/i18n';
import { uploadInChunks } from '@/lib/upload';
import type { AutomationRun } from '@/types/automation';

/** Report Allure của lần chạy: mở, tải lên hay thay, xoá; nói rõ còn giữ bao lâu */
export default function ReportBar({
    project,
    run,
    keep,
    maxMb,
    canManage,
}: {
    project: string;
    run: AutomationRun;
    keep: number;
    maxMb: number;
    canManage: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const input = useRef<HTMLInputElement>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string>();
    const [deleting, setDeleting] = useState(false);
    const url = `/projects/${project}/automation/${run.key}/report`;

    const send = async (file: File) => {
        setError(undefined);
        setProgress(0);
        const problem = await uploadInChunks(url, file, setProgress).catch(
            (e: Error) => e.message,
        );
        setProgress(null);

        if (problem === null) {
            router.reload({ only: ['run'] });
        } else {
            setError(problem);
        }
    };

    if (
        !run.has_report &&
        !run.report_pruned &&
        !run.report_url &&
        !canManage
    ) {
        return null;
    }

    const size = fileSize(run.report_size ?? 0, locale);
    const note = run.has_report
        ? t(
              run.milestone
                  ? 'automation.report.kept'
                  : 'automation.report.keep',
              { size, count: keep },
          )
        : run.report_pruned
          ? t('automation.report.pruned')
          : canManage
            ? t('automation.report.none', { max: maxMb })
            : null;

    return (
        <section
            className="grid gap-3 border-t border-[var(--border)] pt-5"
            aria-label={t('automation.report')}
            data-tour="automation-report"
        >
            <div className="flex flex-wrap items-center gap-3">
                {run.has_report && (
                    <Button asChild data-test="open-report">
                        <Link href={url}>
                            <ChartPie />
                            {t('automation.report.open')}
                        </Link>
                    </Button>
                )}
                {run.report_url && (
                    <Button variant="outline" asChild>
                        <a
                            href={run.report_url}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <ExternalLink />
                            {t('automation.report.external')}
                        </a>
                    </Button>
                )}
                {canManage && (
                    <>
                        <input
                            ref={input}
                            type="file"
                            hidden
                            accept=".html,.htm,.zip"
                            data-test="report-html"
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                e.target.value = '';

                                if (file) {
                                    void send(file);
                                }
                            }}
                        />
                        <Button
                            variant="outline"
                            disabled={progress !== null}
                            data-test="send-report"
                            onClick={() => input.current?.click()}
                        >
                            {progress === null ? <FileUp /> : <Spinner />}
                            {progress === null
                                ? t(
                                      run.has_report
                                          ? 'automation.report.replace'
                                          : 'automation.report.upload',
                                  )
                                : t('automation.report.sending', {
                                      percent: Math.floor(progress * 100),
                                  })}
                        </Button>
                        {run.has_report && (
                            <Button
                                variant="ghost-danger"
                                data-test="delete-report"
                                onClick={() => setDeleting(true)}
                            >
                                <Trash2 />
                                {t('automation.report.delete')}
                            </Button>
                        )}
                    </>
                )}
            </div>
            {note && (
                <p className="muted">
                    <CodeText text={note} />
                </p>
            )}
            {!run.has_report && !run.report_pruned && canManage && (
                <GuideLink guide="cli" />
            )}
            <InputError message={error} />
            {deleting && (
                <ConfirmDialog
                    title={t('automation.report.delete_title', {
                        key: run.key,
                    })}
                    description={t('automation.report.delete_help')}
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
        </section>
    );
}
