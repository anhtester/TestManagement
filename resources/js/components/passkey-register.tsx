import { usePasskeyRegister } from '@laravel/passkeys/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

type Props = {
    onSuccess: () => void;
};

/** Gợi ý tên passkey theo trình duyệt + hệ điều hành ("Chrome · Windows"). */
function guessName(): string {
    const ua = navigator.userAgent;
    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;
    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, os].filter(Boolean).join(' · ');
}

export default function PasskeyRegistration({ onSuccess }: Props) {
    const t = useT();
    const [name, setName] = useState(guessName);
    const [showForm, setShowForm] = useState(false);
    const { register, isLoading, error, isSupported } = usePasskeyRegister({
        onSuccess: () => {
            setName('');
            setShowForm(false);
            onSuccess();
        },
    });

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();

        if (name.trim()) {
            await register(name);
        }
    };

    if (!isSupported) {
        return <p className="muted">{t('settings.passkeys.unsupported')}</p>;
    }

    if (!showForm) {
        return (
            <div className="form-actions">
                <Button variant="outline" onClick={() => setShowForm(true)}>
                    <Plus />
                    {t('settings.passkeys.add')}
                </Button>
            </div>
        );
    }

    return (
        <form
            noValidate
            onSubmit={handleSubmit}
            className="grid gap-4 rounded-[var(--radius-lg)] border border-[var(--border)] bg-[var(--sunken)] p-4"
        >
            <div className="field">
                <Label htmlFor="passkey-name">
                    {t('settings.passkeys.name')}
                </Label>
                <Input
                    id="passkey-name"
                    required
                    type="text"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder={t('settings.passkeys.name_placeholder')}
                    aria-describedby="passkey-name-help"
                    autoFocus
                />
                <p id="passkey-name-help" className="help">
                    {t('settings.passkeys.name_help')}
                </p>
            </div>

            {error && <InputError message={error} />}

            <div className="form-actions">
                <Button
                    type="button"
                    variant="neutral"
                    onClick={() => {
                        setShowForm(false);
                        setName('');
                    }}
                >
                    {t('common.cancel')}
                </Button>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={isLoading || !name.trim()}
                >
                    {isLoading && <Spinner />}
                    {t('settings.passkeys.register')}
                </Button>
            </div>
        </form>
    );
}
