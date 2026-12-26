import StartJob from '@/components/agents/start-job';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

/**
 * Nút chạy ngay ở trang Test case và Bộ test: tự tạo lần chạy rồi giao cho AI, hoặc chỉ tạo lần chạy để tự chấm
 * (người dùng yêu cầu 26-12-2026).
 */
export default function QuickRun({
    project,
    keys,
    suite,
    label,
    test = 'quick-run',
    onStarted,
}: {
    project: string;
    /** TC ID đã chọn */
    keys?: string[];
    /** Chạy cả một bộ test */
    suite?: { id: number; name: string };
    label?: string;
    test?: string;
    onStarted?: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const list = keys ?? [];

    return (
        <StartJob
            project={project}
            target={suite ? { suite: suite.id } : { test_cases: list }}
            name={
                suite?.name ??
                (list.length === 1
                    ? list[0]
                    : t('jobs.selected', {
                          count: formatNumber(list.length, locale),
                      }))
            }
            help={t('jobs.start_quick_help')}
            label={label}
            variant="outline"
            size="sm"
            workflow="execute-test-cases"
            test={test}
            onStarted={onStarted}
        />
    );
}
