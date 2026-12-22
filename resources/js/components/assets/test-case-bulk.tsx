import BulkActions from '@/components/bulk-actions';
import type { BulkAction } from '@/components/bulk-actions';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities } from '@/types/project';

/**
 * Sửa hàng loạt các test case đã tích (đợt 4, tham khảo TestRail, Xray). Máy chủ ghi thành một lô nên thông báo có nút
 * Hoàn tác cả lô.
 */
export default function TestCaseBulk({
    url,
    keys,
    tags,
    can,
    canReview,
    onDone,
}: {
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
                      value: 'priority',
                      label: label('priority'),
                      input: 'select' as const,
                      placeholder: 'Priority',
                      options: ['critical', 'high', 'medium', 'low'].map(
                          (v) => ({ value: v, label: t(`assets.level.${v}`) }),
                      ),
                  },
                  {
                      value: 'add_tag',
                      label: label('add_tag'),
                      input: 'text' as const,
                      placeholder: '@Smoke',
                  },
                  {
                      value: 'remove_tag',
                      label: label('remove_tag'),
                      input: 'select' as const,
                      placeholder: 'Tag',
                      options: tags.map((v) => ({ value: v, label: v })),
                  },
                  {
                      value: 'deprecate',
                      label: label('deprecate'),
                      danger: true,
                      confirm: t('assets.bulk.confirm.deprecate', { count }),
                  },
                  { value: 'restore', label: label('restore') },
              ]
            : []),
        ...(canReview
            ? [
                  {
                      value: 'review',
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
                      label: label('delete'),
                      danger: true,
                      confirm: t('assets.bulk.confirm.delete', { count }),
                  },
              ]
            : []),
    ];

    return (
        <BulkActions
            url={`${url}/bulk`}
            keys={keys}
            actions={actions}
            onDone={onDone}
        />
    );
}
