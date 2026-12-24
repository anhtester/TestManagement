import { ExternalLink } from 'lucide-react';
import { highlight } from '@/lib/highlight';
import { useT } from '@/lib/i18n';
import type { AutomationResult } from '@/types/automation';

/** Dòng mã làm test hỏng: đường dẫn, số dòng (mở được trên GitHub, GitLab) và vài dòng mã quanh đó */
export default function FailurePoint({
    point,
}: {
    point: NonNullable<AutomationResult['point']>;
}) {
    const t = useT();
    const place = `${point.path}:${point.line}`;
    const language = /\.(\w+)$/.exec(point.path)?.[1];

    return (
        <div className="grid gap-2" data-test="failure-point">
            <span className="[overflow-wrap:anywhere]">
                <span className="text-[var(--muted)]">
                    {t('automation.failed_line')}:{' '}
                </span>
                {point.url ? (
                    <a
                        href={point.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="text-link"
                        data-tip={t('automation.open_source')}
                    >
                        <code className="code-inline">{place}</code>{' '}
                        <ExternalLink
                            className="inline size-[var(--icon-sm)]"
                            aria-label={t('automation.open_source')}
                        />
                    </a>
                ) : (
                    <code className="code-inline">{place}</code>
                )}
            </span>
            {point.code.length > 0 && (
                <pre className="code-frame">
                    {point.code.map((c) => {
                        const html = highlight(c.text, language);

                        return (
                            <span
                                key={c.line}
                                className={
                                    c.bad
                                        ? 'code-frame__row is-bad'
                                        : 'code-frame__row'
                                }
                            >
                                <span className="code-frame__no">{c.line}</span>
                                <code
                                    {...(html === null
                                        ? { children: c.text }
                                        : {
                                              dangerouslySetInnerHTML: {
                                                  __html: html,
                                              },
                                          })}
                                />
                            </span>
                        );
                    })}
                </pre>
            )}
        </div>
    );
}
