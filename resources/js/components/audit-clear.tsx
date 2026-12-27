import { router } from '@inertiajs/react';
import {
    CalendarDays,
    CalendarX2,
    CircleCheck,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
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
import { useJson } from '@/hooks/use-json';
import { useSending } from '@/hooks/use-sending';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { daysFromToday, monthsFromToday } from '@/lib/iso-date';

const URL = '/admin/audit';

/** Chọn nhanh: xoá dòng từ bấy nhiêu tháng trước trở về trước */
const QUICK_MONTHS = [3, 6, 12];

const MAX_DAYS = 3650;

type Scope = { before: string } | { all: '1' };

function Actions({
    count,
    failed = false,
    onClose,
    onConfirm,
}: {
    /** null: chưa chọn ngày hoặc đang đếm */
    count: number | null;
    failed?: boolean;
    onClose: () => void;
    onConfirm?: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const sending = useSending();

    return (
        <>
            {failed && (
                <p className="text-[var(--fail)]" role="alert">
                    {t('audit.clear.count_failed')}
                </p>
            )}
            {count === 0 && (
                <p className="muted" role="status">
                    {t('audit.clear.nothing')}
                </p>
            )}
            <DialogFooter className="gap-2">
                <Button type="button" variant="neutral" onClick={onClose}>
                    {t('common.cancel')}
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    data-test="audit-clear-confirm"
                    disabled={!count || sending}
                    onClick={onConfirm}
                >
                    {sending ? <Spinner /> : <Trash2 />}
                    {count
                        ? t('audit.clear.confirm', {
                              count: formatNumber(count, locale),
                          })
                        : t('audit.clear.button')}
                </Button>
            </DialogFooter>
        </>
    );
}

/** Đếm số dòng sẽ mất rồi mới cho bấm xoá. Đổi phạm vi thì đặt key để đếm lại từ đầu. */
function CountedActions({
    query,
    scope,
    onClose,
}: {
    query: Record<string, string>;
    scope: Scope;
    onClose: () => void;
}) {
    const { data, failed } = useJson<number>(
        `${URL}/clearable?${new URLSearchParams({ ...query, ...scope })}`,
    );

    return (
        <Actions
            count={data}
            failed={failed}
            onClose={onClose}
            onConfirm={() =>
                router.delete(URL, {
                    data: { ...query, ...scope },
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        />
    );
}

function Warning() {
    const t = useT();

    return (
        <div className="callout callout-amber">
            <TriangleAlert className="i size-5" aria-hidden="true" />
            <span className="min-w-0">{t('audit.clear.warning')}</span>
        </div>
    );
}

/** Ba cách chọn cùng đổ về một ngày: chọn nhanh, gõ số ngày, chọn trên lịch */
function ByDate({
    query,
    onClose,
}: {
    query: Record<string, string>;
    onClose: () => void;
}) {
    const t = useT();
    const [before, setBefore] = useState('');
    const [days, setDays] = useState('');
    const valid = Number(days) >= 1 && Number(days) <= MAX_DAYS;
    const pick = (date: string) => {
        setBefore(date);
        setDays('');
    };
    const applyDays = () => valid && setBefore(daysFromToday(-Number(days)));

    return (
        <>
            <div className="field">
                <span className="font-semibold" id="audit-clear-quick">
                    {t('audit.clear.quick')}
                </span>
                <div
                    className="flex flex-wrap gap-2"
                    role="group"
                    aria-labelledby="audit-clear-quick"
                >
                    {QUICK_MONTHS.map((months) => {
                        const date = monthsFromToday(-months);

                        return (
                            <button
                                key={months}
                                type="button"
                                className="chip"
                                aria-pressed={before === date}
                                onClick={() => pick(date)}
                            >
                                <CalendarDays
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t(`audit.clear.quick_${months}`)}
                            </button>
                        );
                    })}
                </div>
            </div>
            <div className="field">
                <Label htmlFor="audit-clear-days">
                    {t('audit.clear.days')}
                </Label>
                <div className="flex gap-2">
                    <Input
                        id="audit-clear-days"
                        inputMode="numeric"
                        maxLength={4}
                        className="w-32"
                        placeholder={t('audit.clear.days_example')}
                        value={days}
                        aria-invalid={days !== '' && !valid ? true : undefined}
                        onChange={(e) =>
                            setDays(e.target.value.replace(/\D/g, ''))
                        }
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                applyDays();
                            }
                        }}
                    />
                    <Button
                        type="button"
                        variant="ghost-success"
                        disabled={!valid}
                        data-test="audit-clear-apply"
                        onClick={applyDays}
                    >
                        <CircleCheck />
                        {t('audit.clear.apply')}
                    </Button>
                </div>
                {days !== '' && !valid && (
                    <p className="text-[var(--fail)]" role="alert">
                        {t('check.range', { min: 1, max: MAX_DAYS })}
                    </p>
                )}
            </div>
            <div className="field">
                <Label htmlFor="audit-clear-before">
                    {t('audit.clear.before')}
                </Label>
                <DatePicker
                    id="audit-clear-before"
                    value={before}
                    max={daysFromToday(0)}
                    onChange={pick}
                />
                <p className="help">{t('audit.clear.before_help')}</p>
            </div>
            <Warning />
            {before ? (
                <CountedActions
                    key={before}
                    query={query}
                    scope={{ before }}
                    onClose={onClose}
                />
            ) : (
                <Actions count={null} onClose={onClose} />
            )}
        </>
    );
}

/**
 * Admin xoá nhật ký cho nhẹ (theo mẫu AnhTester LMS, người dùng yêu cầu 28-12-2026): Xoá theo ngày và Xoá tất cả. Đang lọc
 * thì chỉ xoá các dòng khớp bộ lọc, hộp thoại nói rõ.
 */
export default function AuditClear({
    query,
    filtered,
}: {
    /** Bộ lọc và cách sắp xếp đang bật */
    query: Record<string, string>;
    filtered: boolean;
}) {
    const t = useT();
    const [open, setOpen] = useState<'date' | 'all' | null>(null);
    const close = () => setOpen(null);

    return (
        <>
            <Button
                variant="ghost-danger"
                data-test="audit-clear-date"
                onClick={() => setOpen('date')}
            >
                <CalendarX2 />
                {t('audit.clear.by_date')}
            </Button>
            <Button
                variant="destructive"
                data-test="audit-clear-all"
                onClick={() => setOpen('all')}
            >
                <Trash2 />
                {t('audit.clear.all')}
            </Button>
            {open && (
                <Dialog open onOpenChange={(next) => !next && close()}>
                    <DialogContent
                        guard={false}
                        data-no-guard=""
                        className="sm:max-w-xl"
                    >
                        <DialogTitle>
                            {t(
                                open === 'date'
                                    ? 'audit.clear.date_title'
                                    : 'audit.clear.all_title',
                            )}
                        </DialogTitle>
                        <DialogDescription>
                            {t(
                                filtered
                                    ? 'audit.clear.help_filtered'
                                    : 'audit.clear.help',
                            )}
                        </DialogDescription>
                        {open === 'date' ? (
                            <ByDate query={query} onClose={close} />
                        ) : (
                            <>
                                <Warning />
                                <CountedActions
                                    query={query}
                                    scope={{ all: '1' }}
                                    onClose={close}
                                />
                            </>
                        )}
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
