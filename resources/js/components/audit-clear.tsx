import { router } from '@inertiajs/react';
import { Trash2, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

/** Số dòng xoá được theo từng mức tuổi (ngày; 0 là mọi thời gian), đã tính bộ lọc đang bật */
export type Clearable = { days: number; count: number }[];

/** Admin xoá nhật ký cũ cho nhẹ: chọn tuổi, thấy số dòng sẽ mất rồi mới xoá. Đang lọc thì chỉ xoá trong bộ lọc. */
export default function AuditClear({
    clearable,
    query,
    filtered,
}: {
    /** Chỉ có sau khi mở hộp: đếm mọi mức tuổi tốn thời gian */
    clearable: Clearable | undefined;
    query: Record<string, string>;
    filtered: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const [asking, setAsking] = useState(false);
    const [loading, setLoading] = useState(false);
    const [picked, setPicked] = useState<string | null>(null);

    // chưa chọn thì lấy mức xoá ít nhất mà vẫn có dòng để xoá
    const ages = [...(clearable ?? [])].sort(
        (a, b) => (a.days || -1) - (b.days || -1),
    );
    const days =
        picked ??
        String([...ages].reverse().find((a) => a.count > 0)?.days ?? 0);
    const count = ages.find((a) => String(a.days) === days)?.count ?? 0;
    const open = () =>
        router.reload({
            only: ['clearable'],
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
            onSuccess: () => {
                setPicked(null);
                setAsking(true);
            },
        });

    return (
        <>
            <Button
                variant="ghost-danger"
                disabled={loading}
                data-test="audit-clear"
                data-tour="audit-clear"
                onClick={open}
            >
                {loading ? <Spinner /> : <Trash2 />}
                {t('audit.clear.button')}
            </Button>
            {asking && (
                <ConfirmDialog
                    title={t('audit.clear.title')}
                    description={t(
                        filtered
                            ? 'audit.clear.help_filtered'
                            : 'audit.clear.help',
                    )}
                    confirm={t('audit.clear.confirm', {
                        count: formatNumber(count, locale),
                    })}
                    disabled={count === 0}
                    onClose={() => setAsking(false)}
                    onConfirm={() =>
                        router.delete('/admin/audit', {
                            data: { ...query, days },
                            preserveScroll: true,
                            onSuccess: () => setAsking(false),
                        })
                    }
                >
                    <div className="field">
                        <Label htmlFor="audit-clear-days">
                            {t('audit.clear.age')}
                        </Label>
                        <Combobox
                            id="audit-clear-days"
                            value={days}
                            options={ages.map((a) => ({
                                value: String(a.days),
                                label: `${
                                    a.days === 0
                                        ? t('audit.clear.any_age')
                                        : t('audit.clear.older', {
                                              count: a.days,
                                          })
                                } · ${t('audit.clear.rows', { count: formatNumber(a.count, locale) })}`,
                            }))}
                            onChange={setPicked}
                        />
                    </div>
                    <div className="callout callout-amber">
                        <TriangleAlert
                            className="i size-5"
                            aria-hidden="true"
                        />
                        <span className="min-w-0">
                            {t('audit.clear.warning')}
                        </span>
                    </div>
                </ConfirmDialog>
            )}
        </>
    );
}
