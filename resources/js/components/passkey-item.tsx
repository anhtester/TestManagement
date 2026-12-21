import { KeyRound, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useT } from '@/lib/i18n';
import type { Passkey } from '@/types/auth';

type Props = {
    passkey: Passkey;
    onDelete: (id: number, onError: () => void) => void;
};

export default function PasskeyItem({ passkey, onDelete }: Props) {
    const t = useT();
    const [isDeleting, setIsDeleting] = useState(false);

    const handleDelete = () => {
        setIsDeleting(true);
        onDelete(passkey.id, () => setIsDeleting(false));
    };

    return (
        <div className="flex items-center justify-between gap-4 border-b border-[var(--border)] p-4 last:border-b-0">
            <div className="flex min-w-0 items-center gap-4">
                <span
                    className="stat__icon tone-slate flex-none"
                    aria-hidden="true"
                >
                    <KeyRound />
                </span>
                <div className="grid min-w-0 gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold break-words">
                            {passkey.name}
                        </span>
                        {passkey.authenticator && (
                            <span className="tag">{passkey.authenticator}</span>
                        )}
                    </div>
                    <p className="muted">
                        {t('settings.passkeys.added', {
                            when: passkey.created_at_diff,
                        })}
                        {passkey.last_used_at_diff && (
                            <>
                                {' '}
                                ·{' '}
                                {t('settings.passkeys.last_used', {
                                    when: passkey.last_used_at_diff,
                                })}
                            </>
                        )}
                    </p>
                </div>
            </div>

            <Dialog>
                <Tooltip>
                    <TooltipTrigger asChild>
                        <DialogTrigger asChild>
                            <Button
                                variant="ghost-danger"
                                size="icon"
                                aria-label={t('settings.passkeys.remove')}
                            >
                                <Trash2 />
                            </Button>
                        </DialogTrigger>
                    </TooltipTrigger>
                    <TooltipContent>
                        {t('settings.passkeys.remove')}
                    </TooltipContent>
                </Tooltip>
                <DialogContent>
                    <DialogTitle>{t('settings.passkeys.remove')}</DialogTitle>
                    <DialogDescription>
                        {t('settings.passkeys.remove_text', {
                            name: passkey.name,
                        })}
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="neutral">
                                {t('common.cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={handleDelete}
                            disabled={isDeleting}
                        >
                            {isDeleting && <Spinner />}
                            {t('settings.passkeys.remove')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
