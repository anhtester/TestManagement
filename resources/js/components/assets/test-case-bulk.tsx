import {
    Archive,
    ArchiveRestore,
    Check,
    ClipboardCheck,
    Copy,
    SignalHigh,
    Tags,
    Trash2,
} from 'lucide-react';
import BulkActions from '@/components/bulk-actions';
import type { BulkAction } from '@/components/bulk-actions';
import { levelIcon } from '@/components/asset-pills';
import QuickRun from '@/components/runs/quick-run';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities } from '@/types/project';

/**
 * Sửa hàng loạt các test case đã tích (đợt 4, tham khảo TestRail, Xray). Máy chủ ghi thành một lô nên thông báo có nút
 * Hoàn tác cả lô.
 */
export default function TestCaseBulk({
    project,
    url,
    keys,
    tags,
    can,
    canReview,
    onDone,
}: {
    project: string;
    url: string;
    keys: string[];
    tags: string[];
    can: ProjectAbilities;
    canReview: boolean;
    onDone: () => void;
}) {
    const t = useT();
    const count = formatNumber(keys.length, useLocale());
    const label = (a: string) => t(`assets.bulk.action.${a}`);
    const actions: BulkAction[] = [
        ...(can.editTestCases
            ? [
                  {
                      value: 'duplicate',
                      direct: true,
                      icon: <Copy />,
                      label: label('duplicate'),
                      confirm: t('assets.bulk.confirm.duplicate', { count }),
                  },
                  {
                      value: 'priority',
                      icon: <SignalHigh />,
                      label: label('priority'),
                      input: 'select' as const,
                      placeholder: 'Priority',
                      options: (
                          ['critical', 'high', 'medium', 'low'] as const
                      ).map((v) => ({
                          value: v,
                          label: t(`assets.level.${v}`),
                          icon: levelIcon(v),
                      })),
                  },
                  {
                      value: 'add_tag',
                      icon: <Tags />,
                      label: label('add_tag'),
                      input: 'text' as const,
                      placeholder: '@Smoke',
                  },
                  {
                      value: 'remove_tag',
                      icon: <Tags />,
                      label: label('remove_tag'),
                      input: 'select' as const,
                      placeholder: 'Tag',
                      options: tags.map((v) => ({ value: v, label: v })),
                  },
                  {
                      value: 'deprecate',
                      icon: <Archive />,
                      label: label('deprecate'),
                      danger: true,
                      confirm: t('assets.bulk.confirm.deprecate', { count }),
                  },
                  {
                      value: 'restore',
                      label: label('restore'),
                      icon: <ArchiveRestore />,
                  },
              ]
            : []),
        ...(canReview
            ? [
                  {
                      value: 'approve',
                      direct: true,
                      icon: <Check />,
                      label: t('assets.review.approved'),
                      send: { action: 'review', value: 'approved' },
                      tone: 'success' as const,
                      confirm: t('assets.bulk.confirm.approve', { count }),
                  },
                  {
                      value: 'review',
                      icon: <ClipboardCheck />,
                      label: label('review'),
                      input: 'select' as const,
                      placeholder: t('audit.field.review_status'),
                      options: ['draft', 'in_review', 'approved'].map((v) => ({
                          value: v,
                          label: t(`audit.value.${v}`),
                      })),
                  },
              ]
            : []),
        ...(can.deleteTestCases
            ? [
                  {
                      value: 'delete',
                      direct: true,
                      icon: <Trash2 />,
                      label: label('delete'),
                      danger: true,
                      confirm: t('assets.bulk.confirm.delete', { count }),
                  },
              ]
            : []),
    ];

    return (
        <>
            {can.manageRuns && (
                <QuickRun
                    project={project}
                    keys={keys}
                    label={t('jobs.run_selected')}
                    test="bulk-run"
                    onStarted={onDone}
                />
            )}
            <BulkActions
                url={`${url}/bulk`}
                keys={keys}
                actions={actions}
                onDone={onDone}
            />
        </>
    );
}
