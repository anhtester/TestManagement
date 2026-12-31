import { Link } from '@inertiajs/react';
import QuickRun from '@/components/runs/quick-run';
import { OutcomeIcon } from '@/components/runs/pills';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { rerunLabel } from '@/lib/rerun';
import type { Outcome } from '@/types/run';

/** Test case theo kết quả gần nhất; keys: TC ID của các mục Fail và Blocked, để chạy lại ngay */
export type LatestCounts = {
    counts: Record<Outcome | 'untested', number>;
    keys: Partial<Record<'fail' | 'blocked', string[]>>;
};

const ORDER = ['fail', 'blocked', 'untested', 'skipped', 'pass'] as const;

/**
 * Hàng nút lọc nhanh theo kết quả gần nhất, kèm nút chạy lại các mục Fail, Blocked (người dùng yêu cầu 26-12-2026: lọc được
 * test case fail để chạy lại, ở cả trang Test case và Chạy test).
 */
export default function LatestBar({
    project,
    latest,
    value,
    href,
    canRun,
}: {
    project: string;
    latest: LatestCounts;
    /** Kết quả đang lọc; trang Chạy test không lọc tại chỗ thì để trống */
    value: string;
    href: (result: string) => string;
    canRun: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const failed = value === 'blocked' ? [] : (latest.keys.fail ?? []);
    const blocked = value === 'fail' ? [] : (latest.keys.blocked ?? []);
    const keys = [...failed, ...blocked];
    const shown = ORDER.filter((r) => latest.counts[r] > 0 || r === value);

    if (shown.length === 0) {
        return null;
    }

    return (
        <div
            className="flex flex-wrap items-center gap-2"
            role="group"
            aria-label={t('runs.last_result')}
            data-test="latest-bar"
        >
            <span className="text-[var(--muted)]">{t('runs.last_result')}</span>
            {shown.map((result) => (
                <Link
                    key={result}
                    className="chip"
                    href={href(result === value ? '' : result)}
                    aria-current={result === value ? 'true' : undefined}
                    data-test={`latest-${result}`}
                    preserveScroll
                    preserveState
                >
                    <OutcomeIcon
                        result={result === 'untested' ? null : result}
                    />
                    {t(`runs.outcome.${result}`)}{' '}
                    {formatNumber(latest.counts[result], locale)}
                </Link>
            ))}
            {canRun && keys.length > 0 && (
                <QuickRun
                    project={project}
                    keys={keys}
                    label={t(rerunLabel(failed.length, blocked.length), {
                        count: formatNumber(keys.length, locale),
                    })}
                    test="rerun-failed"
                />
            )}
        </div>
    );
}
