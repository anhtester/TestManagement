import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';

/** Ô gõ câu xác nhận trong hộp thoại của việc không quay lại được. Server so ở App\Support\ConfirmPhrase */
export default function ConfirmPhrase({
    id,
    phrase,
    value,
    error,
    disabled,
    onChange,
    onSubmit,
}: {
    id: string;
    phrase: string;
    value: string;
    error?: string;
    disabled?: boolean;
    onChange: (value: string) => void;
    onSubmit: () => void;
}) {
    const t = useT();

    return (
        <form
            noValidate
            className="field"
            onSubmit={(e) => {
                e.preventDefault();

                if (value !== '') {
                    onSubmit();
                }
            }}
        >
            <Label htmlFor={id}>
                <CodeText text={t('admin.wipe.type', { phrase })} />
            </Label>
            <Input
                id={id}
                autoComplete="off"
                disabled={disabled}
                value={value}
                aria-invalid={error ? true : undefined}
                onChange={(e) => onChange(e.target.value)}
            />
            <InputError message={error} />
        </form>
    );
}
