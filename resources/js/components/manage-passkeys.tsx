import { router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import Heading from '@/components/heading';
import PasskeyItem from '@/components/passkey-item';
import PasskeyRegistration from '@/components/passkey-register';
import { useT } from '@/lib/i18n';
import type { Passkey } from '@/types/auth';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

export default function ManagePasskeys(props: Props) {
    const t = useT();
    const passkeys = props.passkeys ?? [];

    const handleDelete = (id: number, onError: () => void) => {
        router.delete(destroy.url(id), { preserveScroll: true, onError });
    };

    if (!(props.canManagePasskeys ?? false)) {
        return null;
    }

    return (
        <section className="card grid gap-5">
            <Heading
                variant="small"
                title={t('settings.passkeys.title')}
                description={t('settings.passkeys.description')}
            />

            <div className="overflow-hidden rounded-[var(--radius-lg)] border border-[var(--border)]">
                {passkeys.length > 0 ? (
                    passkeys.map((passkey) => (
                        <PasskeyItem
                            key={passkey.id}
                            passkey={passkey}
                            onDelete={handleDelete}
                        />
                    ))
                ) : (
                    <div className="empty">
                        <span
                            className="stat__icon tone-blue"
                            aria-hidden="true"
                        >
                            <KeyRound />
                        </span>
                        <strong className="text-[var(--text)]">
                            {t('settings.passkeys.empty_title')}
                        </strong>
                        <span>{t('settings.passkeys.empty_text')}</span>
                    </div>
                )}
            </div>

            <PasskeyRegistration onSuccess={() => router.reload()} />
        </section>
    );
}
