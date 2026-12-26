import ItemText from '@/components/item-text';
import { formatDateTime } from '@/lib/audit';
import { Link, router } from '@inertiajs/react';
import HScroll from '@/components/h-scroll';
import { listUrl } from '@/lib/list-url';
import NumberLink from '@/components/number-link';
import { tableWidth } from '@/lib/utils';
import { Bug, CirclePlay, ShieldCheck, ShieldOff } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { PlatformLabel } from '@/components/asset-pills';
import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
import { CriterionPill, RECOMMENDATION } from '@/components/plans/pills';
import { OutcomeLegend, ResultBar, SeverityDot } from '@/components/runs/pills';
import { TicketStatusPill } from '@/components/tickets/pills';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useSending } from '@/hooks/use-sending';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import type { CriterionResult, ReleaseReportData } from '@/types/plan';
import { SEVERITIES } from '@/types/run';

function Section({
    title,
    help,
    children,
}: {
    title: string;
    help?: string;
    children: ReactNode;
}) {
    return (
        <section className="card grid min-w-0 gap-4">
            <header className="grid gap-1">
                <h3>{title}</h3>
                {help && (
                    <p className="muted">
                        <CodeText text={help} />
                    </p>
                )}
            </header>
            {children}
        </section>
    );
}

/** Danh sách mã dài: hiện hết, xuống dòng */
function Codes({
    items,
    total,
    href,
}: {
    items: string[];
    total: number;
    href: string;
}) {
    const t = useT();

    return (
        <span className="flex flex-wrap gap-2">
            {items.map((key) => (
                <Link key={key} className="code-chip" href={`${href}${key}`}>
                    {key}
                </Link>
            ))}
            {total > items.length && (
                <span className="text-[var(--muted)]">
                    {t('plans.more', { count: total - items.length })}
                </span>
            )}
        </span>
    );
}

function WaiveDialog({
    criterion,
    url,
    onClose,
}: {
    criterion: CriterionResult;
    url: string;
    onClose: () => void;
}) {
    const t = useT();
    const sending = useSending();
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const waive = (accept = false) =>
        router.post(
            url,
            {
                id: criterion.id,
                action: 'waive',
                note,
                ...(accept ? { accept_secret: true } : {}),
            },
            { preserveScroll: true, onSuccess: onClose, onError: setErrors },
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{t('plans.waive')}</DialogTitle>
                <DialogDescription>
                    {t('plans.waive_help', {
                        name:
                            criterion.text ??
                            t(`plans.criterion.${criterion.id}`),
                    })}
                </DialogDescription>
                <div className="field">
                    <Label htmlFor="waive-note">{t('plans.waive_note')}</Label>
                    <Textarea
                        id="waive-note"
                        rows={3}
                        maxLength={2000}
                        value={note}
                        placeholder={t('plans.waive_placeholder')}
                        aria-invalid={errors.note ? true : undefined}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <InputError message={errors.note} />
                    <SecretWarning
                        message={errors.secret}
                        disabled={sending}
                        onAccept={() => waive(true)}
                    />
                </div>
                <DialogFooter className="gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        variant="success"
                        data-test="confirm-waive"
                        disabled={sending}
                        onClick={() => waive()}
                    >
                        {sending && <Spinner />}
                        {t('plans.waive_confirm')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Báo cáo go / no-go: khuyến nghị, vùng chưa test đứng trước mọi tỷ lệ, tiêu chí exit, kết quả theo module × nền tảng, lỗi,
 * độ phủ, automation và checklist báo riêng. Số tính trực tiếp, không lưu.
 */
export default function ReleaseReport({
    project,
    slug,
    report,
    canDecide,
    canManage,
}: {
    project: string;
    slug: string;
    report: ReleaseReportData;
    /** Duyệt ngoại lệ */
    canDecide: boolean;
    /** Chấm tiêu chí riêng của dự án */
    canManage: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project}`;
    /** Kết quả chỉ tính lần chạy của mốc này, như báo cáo */
    const cases = (filters: Record<string, string>) =>
        listUrl(`${root}/test-cases`, { milestone: slug, ...filters });
    const url = `${root}/plans/${slug}/criteria`;
    const [waiving, setWaiving] = useState<CriterionResult | null>(null);
    const n = (value: number) => formatNumber(value, locale);
    const rate = (value: number | null) =>
        value === null ? '-' : `${n(value)}%`;
    const [, tone, Icon] = RECOMMENDATION[report.recommendation];
    const untested = report.units.filter((u) => u.state !== 'run');
    const open = report.criteria.filter((c) =>
        ['unmet', 'not_met', 'pending'].includes(c.status),
    );
    const act = (id: string, action: string) =>
        router.post(url, { id, action }, { preserveScroll: true });
    const actual = (c: CriterionResult) =>
        c.kind === 'manual' || c.actual === null
            ? '-'
            : c.unit === 'percent'
              ? rate(c.actual)
              : n(c.actual);

    return (
        <>
            <div className={`callout ${tone}`} data-test="recommendation">
                <Icon className="i size-6" aria-hidden="true" />
                <div className="grid min-w-0 gap-2">
                    <strong className="text-[length:var(--fs-lead)]">
                        {t(`plans.recommend_long.${report.recommendation}`)}
                    </strong>
                    <span>
                        {t(`plans.recommend_help.${report.recommendation}`, {
                            count: n(open.length),
                        })}
                    </span>
                    <span>{t('plans.recommend_owner')}</span>
                </div>
            </div>
            {report.criteria_changed_late && (
                <div className="callout callout-amber">
                    <span>{t('plans.criteria_changed')}</span>
                </div>
            )}

            <Section
                title={t('plans.section.untested')}
                help={t('plans.section.untested_help')}
            >
                {untested.length === 0 && report.total.untested === 0 ? (
                    <span className="outcome-icon is-pass gap-2">
                        {t('plans.nothing_untested')}
                    </span>
                ) : (
                    <ul className="grid gap-3">
                        {report.units
                            .filter(
                                (u) =>
                                    u.state !== 'run' ||
                                    u.counts.untested + u.counts.skipped > 0,
                            )
                            .map((u) => (
                                <li
                                    key={`${u.module.prefix}-${u.platform}`}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-1"
                                >
                                    <strong>{u.module.name}</strong>
                                    <PlatformLabel platform={u.platform} />
                                    <span className="text-[var(--muted)]">
                                        {u.state === 'run'
                                            ? (['untested', 'skipped'] as const)
                                                  .filter(
                                                      (kind) =>
                                                          u.counts[kind] > 0,
                                                  )
                                                  .map((kind) => (
                                                      <NumberLink
                                                          key={kind}
                                                          className="mr-4"
                                                          href={cases({
                                                              module: u.module
                                                                  .prefix,
                                                              platform:
                                                                  u.platform,
                                                              result: kind,
                                                          })}
                                                      >
                                                          {n(u.counts[kind])}{' '}
                                                          {t(
                                                              `runs.outcome.${kind}`,
                                                          )}
                                                      </NumberLink>
                                                  ))
                                            : t(`plans.unit_state.${u.state}`)}
                                    </span>
                                </li>
                            ))}
                    </ul>
                )}
            </Section>

            <Section
                title={t('plans.criteria')}
                help={t('plans.section.criteria_help')}
            >
                <HScroll className="table-wrap">
                    <table
                        className="table"
                        style={{ minWidth: tableWidth(820) }}
                    >
                        <thead>
                            <tr>
                                <th scope="col">{t('plans.criterion_name')}</th>
                                <th scope="col" className="text-right">
                                    {t('plans.threshold')}
                                </th>
                                <th scope="col" className="text-right">
                                    {t('plans.actual')}
                                </th>
                                <th scope="col">{t('runs.result')}</th>
                                <th scope="col">
                                    <span className="sr-only">
                                        {t('common.actions')}
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {report.criteria.map((c) => (
                                <tr key={c.id} data-test={`criterion-${c.id}`}>
                                    <td>
                                        {c.text ?? t(`plans.criterion.${c.id}`)}
                                        {c.waiver && (
                                            <span className="block text-[var(--muted)]">
                                                {t('plans.waived_by', {
                                                    name: c.waiver.by,
                                                    date: formatDate(
                                                        c.waiver.at,
                                                        locale,
                                                    ),
                                                    note: c.waiver.note,
                                                })}
                                            </span>
                                        )}
                                    </td>
                                    <td className="text-right whitespace-nowrap">
                                        {c.kind === 'manual'
                                            ? '-'
                                            : `${c.kind === 'max' ? '≤' : '≥'} ${n(c.threshold ?? 0)}${c.unit === 'percent' ? '%' : ''}`}
                                    </td>
                                    <td className="text-right whitespace-nowrap">
                                        {actual(c)}
                                    </td>
                                    <td>
                                        <CriterionPill status={c.status} />
                                    </td>
                                    <td>
                                        <span className="flex flex-wrap justify-end gap-2">
                                            {c.kind === 'manual' &&
                                                canManage &&
                                                (
                                                    ['met', 'not_met'] as const
                                                ).map((action) => (
                                                    <button
                                                        key={action}
                                                        type="button"
                                                        className="chip"
                                                        aria-pressed={
                                                            c.status ===
                                                                action ||
                                                            (action ===
                                                                'not_met' &&
                                                                c.status ===
                                                                    'waived')
                                                        }
                                                        onClick={() =>
                                                            act(
                                                                c.id,
                                                                c.status ===
                                                                    action
                                                                    ? 'pending'
                                                                    : action,
                                                            )
                                                        }
                                                    >
                                                        {t(
                                                            `plans.criterion_status.${action}`,
                                                        )}
                                                    </button>
                                                ))}
                                            {canDecide &&
                                                ['unmet', 'not_met'].includes(
                                                    c.status,
                                                ) && (
                                                    <Button
                                                        variant="ghost-success"
                                                        size="sm"
                                                        data-test={`waive-${c.id}`}
                                                        onClick={() =>
                                                            setWaiving(c)
                                                        }
                                                    >
                                                        <ShieldCheck />
                                                        {t('plans.waive')}
                                                    </Button>
                                                )}
                                            {canDecide &&
                                                c.status === 'waived' && (
                                                    <Button
                                                        variant="ghost-danger"
                                                        size="sm"
                                                        onClick={() =>
                                                            act(c.id, 'unwaive')
                                                        }
                                                    >
                                                        <ShieldOff />
                                                        {t('plans.unwaive')}
                                                    </Button>
                                                )}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </HScroll>
            </Section>

            <Section
                title={t('plans.section.results')}
                help={t('plans.section.results_help')}
            >
                {report.units.length === 0 ? (
                    <div className="empty">{t('plans.no_units')}</div>
                ) : (
                    <HScroll className="table-wrap">
                        <table
                            className="table"
                            style={{ minWidth: tableWidth(860) }}
                        >
                            <thead>
                                <tr>
                                    <th scope="col">{t('assets.module')}</th>
                                    <th scope="col">
                                        {t('audit.field.platform')}
                                    </th>
                                    <th scope="col" className="w-[42%]">
                                        {t('runs.result')}
                                    </th>
                                    <th scope="col" className="text-right">
                                        {t('plans.pass_rate')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.units.map((u) => (
                                    <tr
                                        key={`${u.module.prefix}-${u.platform}`}
                                    >
                                        <td>
                                            <Link
                                                className="text-link"
                                                href={`${root}/test-cases?module=${u.module.prefix}&platform=${u.platform}&state=active`}
                                            >
                                                {u.module.name}
                                            </Link>
                                        </td>
                                        <td>
                                            <PlatformLabel
                                                platform={u.platform}
                                            />
                                        </td>
                                        <td>
                                            {u.state === 'no_cases' ? (
                                                t('plans.unit_state.no_cases')
                                            ) : (
                                                <span className="grid gap-2">
                                                    <ResultBar
                                                        stats={u.counts}
                                                    />
                                                    <OutcomeLegend
                                                        stats={u.counts}
                                                        href={(result) =>
                                                            cases({
                                                                module: u.module
                                                                    .prefix,
                                                                platform:
                                                                    u.platform,
                                                                result,
                                                            })
                                                        }
                                                    />
                                                </span>
                                            )}
                                        </td>
                                        <td className="text-right">
                                            {rate(u.rate)}
                                        </td>
                                    </tr>
                                ))}
                                <tr>
                                    <td colSpan={2}>
                                        <strong>{t('plans.total')}</strong>
                                    </td>
                                    <td>
                                        <span className="grid gap-2">
                                            <ResultBar stats={report.total} />
                                            <OutcomeLegend
                                                stats={report.total}
                                                href={(result) =>
                                                    report.scoped
                                                        ? null
                                                        : cases({ result })
                                                }
                                            />
                                        </span>
                                    </td>
                                    <td className="text-right">
                                        <strong>{rate(report.rate)}</strong>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </HScroll>
                )}
            </Section>

            <Section
                title={t('plans.section.bugs', { count: n(report.bugs.total) })}
                help={t('plans.section.bugs_help')}
            >
                {report.bugs.total === 0 ? (
                    <div className="empty">
                        <Bug aria-hidden="true" />
                        {t('plans.no_bugs')}
                    </div>
                ) : (
                    <>
                        <span className="flex flex-wrap gap-x-5 gap-y-1">
                            {SEVERITIES.filter(
                                (s) => report.bugs.severity[s],
                            ).map((s) => (
                                <span key={s} className="inline-flex gap-2">
                                    <SeverityDot severity={s} />
                                    {n(report.bugs.severity[s] ?? 0)}
                                </span>
                            ))}
                            {report.bugs.unrated > 0 && (
                                <span className="text-[var(--muted)]">
                                    {t('plans.bugs_unrated', {
                                        count: n(report.bugs.unrated),
                                    })}
                                </span>
                            )}
                        </span>
                        <ul className="grid gap-0">
                            {report.bugs.items.map((b) => (
                                <li
                                    key={b.number}
                                    className="grid gap-1 border-t border-[var(--border)] py-3 first:border-t-0"
                                >
                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <Link
                                            className="code-chip"
                                            href={`${root}/ticket/${b.key}`}
                                        >
                                            {b.key}
                                        </Link>
                                        <SeverityDot severity={b.severity} />
                                        <TicketStatusPill
                                            status={b.status}
                                            info={b.status_info}
                                        />
                                        <span className="text-[var(--muted)]">
                                            <ItemText
                                                text={[b.module, b.tc_id]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            />
                                        </span>
                                    </span>
                                    <Link
                                        className="text-link"
                                        href={`${root}/ticket/${b.key}`}
                                    >
                                        {b.title}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        {report.bugs.total > report.bugs.items.length && (
                            <NumberLink
                                className="text-[var(--muted)]"
                                href={`${root}/tickets/list?type=bug&state=open&release=${slug}`}
                            >
                                {t('reports.bugs_more', {
                                    count: n(
                                        report.bugs.total -
                                            report.bugs.items.length,
                                    ),
                                })}
                            </NumberLink>
                        )}
                    </>
                )}
            </Section>

            <Section title={t('plans.section.coverage')}>
                <ul className="grid gap-3">
                    <li className="grid gap-2">
                        <span>
                            {t('plans.coverage_line', {
                                covered: n(report.coverage.covered),
                                total: n(report.coverage.total),
                            })}
                        </span>
                        {report.coverage.missing.length > 0 && (
                            <Codes
                                items={report.coverage.missing}
                                total={
                                    report.coverage.total -
                                    report.coverage.covered
                                }
                                href={`${root}/requirements?open=`}
                            />
                        )}
                    </li>
                    <li className="grid gap-2">
                        <span>
                            {t('plans.critical_line', {
                                passed: n(report.critical_requirements.passed),
                                total: n(report.critical_requirements.total),
                            })}
                        </span>
                        {report.critical_requirements.missing.length > 0 && (
                            <Codes
                                items={report.critical_requirements.missing}
                                total={
                                    report.critical_requirements.total -
                                    report.critical_requirements.passed
                                }
                                href={`${root}/requirements?open=`}
                            />
                        )}
                    </li>
                    <li>
                        <NumberLink
                            href={
                                report.scoped
                                    ? null
                                    : `${root}/automation/cases?kind=automated`
                            }
                        >
                            {t('plans.automation_line', {
                                automated: n(report.automation.automated),
                                total: n(report.automation.total),
                                pass: n(report.automation.pass),
                                fail: n(report.automation.fail),
                                flaky: n(report.automation.flaky),
                            })}
                        </NumberLink>
                    </li>
                </ul>
            </Section>

            {report.checklists.length > 0 && (
                <Section
                    title={t('plans.section.checklists')}
                    help={t('plans.section.checklists_help')}
                >
                    <ul className="grid gap-5">
                        {report.checklists.map((c) => (
                            <li key={c.id} className="grid gap-2">
                                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <Link
                                        className="code-chip"
                                        href={`${root}/plans/checklists/${c.id}`}
                                    >
                                        {c.code}
                                    </Link>
                                    <PlatformLabel platform={c.platform} />
                                    {c.p1_failed > 0 && (
                                        <span className="pill pill-no-dot pill-red">
                                            {t('plans.p1_failed', {
                                                count: n(c.p1_failed),
                                            })}
                                        </span>
                                    )}
                                    <span className="text-[var(--muted)]">
                                        {[
                                            c.build,
                                            c.date &&
                                                formatDateTime(c.date, locale),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                                <Link
                                    className="text-link"
                                    href={`${root}/plans/checklists/${c.id}`}
                                >
                                    {c.title}
                                </Link>
                                <ResultBar stats={c.counts} />
                                <OutcomeLegend stats={c.counts} />
                            </li>
                        ))}
                    </ul>
                </Section>
            )}

            {report.units.length > 0 && report.total.untested > 0 && (
                <p className="muted flex items-center gap-2">
                    <CirclePlay
                        className="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {t('plans.count_note')}
                </p>
            )}

            {waiving && (
                <WaiveDialog
                    criterion={waiving}
                    url={url}
                    onClose={() => setWaiving(null)}
                />
            )}
        </>
    );
}
