import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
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
import { useT } from '@/lib/i18n';

/** Hộp hỏi lý do trước khi làm: trả test case về nháp, đóng bug không phải lỗi. */
export default function ReasonDialog({
    title,
    description,
    label,
    confirm,
    field,
    url,
    method = 'post',
    data,
    required = false,
    maxLength = 5000,
    onClose,
}: {
    title: string;
    description: string;
    label: string;
    confirm: string;
    /** tên trường máy chủ nhận */
    field: string;
    url: string;
    method?: 'post' | 'patch';
    data?: Record<string, string>;
    required?: boolean;
    maxLength?: number;
    onClose: () => void;
}) {
    const t = useT();
    const form = useForm({ text: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...data,
            [field]: draft.text.trim() || null,
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.submit(method, url, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <div className="field">
                        <Label htmlFor="reason">{label}</Label>
                        <Textarea
                            id="reason"
                            rows={4}
                            maxLength={maxLength}
                            required={required}
                            value={form.data.text}
                            aria-invalid={errors[field] ? true : undefined}
                            onChange={(e) =>
                                form.setData('text', e.target.value)
                            }
                        />
                        <InputError message={errors[field]} />
                    </div>
                    <SecretWarning
                        message={errors.secret}
                        disabled={form.processing}
                        onAccept={() => submit(true)}
                    />
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={onClose}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            data-test="save-reason"
                            disabled={
                                form.processing ||
                                (required && form.data.text.trim() === '')
                            }
                        >
                            {form.processing && <Spinner />}
                            {confirm}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
