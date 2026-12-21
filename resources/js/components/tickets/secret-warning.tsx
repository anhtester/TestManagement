import { ShieldAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';

/** Nội dung có chuỗi trông như mật khẩu: người viết xem lại, hoặc xác nhận là dữ liệu thử rồi lưu */
export default function SecretWarning({
    message,
    disabled,
    onAccept,
}: {
    message: string | undefined;
    disabled: boolean;
    onAccept: () => void;
}) {
    const t = useT();

    return message ? (
        <div className="callout callout-amber" role="alert">
            <ShieldAlert
                className="i size-5 text-[var(--block)]"
                aria-hidden="true"
            />
            <div className="grid gap-3">
                <span>
                    {message} {t('tickets.secret_help')}
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="justify-self-start"
                    disabled={disabled}
                    onClick={onAccept}
                    data-test="accept-secret"
                >
                    {t('tickets.secret_accept')}
                </Button>
            </div>
        </div>
    ) : null;
}
