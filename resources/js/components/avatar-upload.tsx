import { router, usePage } from '@inertiajs/react';
import { ImageUp, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AvatarController from '@/actions/App/Http/Controllers/Settings/AvatarController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useInitials } from '@/hooks/use-initials';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * Ảnh đại diện: ô chọn file của UI Kit (.file, bấm hoặc kéo thả), tải lên ngay khi chọn.
 * Kiểm loại và dung lượng ở trình duyệt để báo sớm; server kiểm lại và vẽ lại ảnh (AvatarController).
 */
export default function AvatarUpload({ maxKb }: { maxKb: number }) {
    const t = useT();
    const getInitials = useInitials();
    const { auth } = usePage().props;
    const [error, setError] = useState<string | undefined>();
    const [progress, setProgress] = useState<number | null>(null);
    const [drag, setDrag] = useState(false);

    const upload = (file: File | undefined) => {
        setDrag(false);

        if (!file) {
            return;
        }

        if (!TYPES.includes(file.type)) {
            setError(t('settings.avatar.wrong_type'));

            return;
        }

        if (file.size > maxKb * 1024) {
            setError(t('settings.avatar.too_large'));

            return;
        }

        setError(undefined);
        setProgress(0);
        router.post(
            AvatarController.update.url(),
            { avatar: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onProgress: (e) => setProgress(Math.round(e?.percentage ?? 0)),
                onError: (errors) => setError(errors.avatar),
                onFinish: () => setProgress(null),
            },
        );
    };

    const remove = () => {
        router.delete(AvatarController.destroy.url(), { preserveScroll: true });
    };

    return (
        <section className="card grid gap-5">
            <Heading
                variant="small"
                title={t('settings.avatar.title')}
                description={t('settings.avatar.description')}
            />

            <div className="flex flex-wrap items-center gap-5">
                <Avatar className="size-24 flex-none rounded-full">
                    {auth.user.avatar && (
                        <AvatarImage
                            src={auth.user.avatar}
                            alt={auth.user.name}
                        />
                    )}
                    <AvatarFallback className="rounded-full bg-[var(--accent-bg)] text-3xl font-bold text-[var(--accent)]">
                        {getInitials(auth.user.name)}
                    </AvatarFallback>
                </Avatar>

                <div className="grid min-w-[min(100%,280px)] flex-1 content-start gap-2">
                    <label
                        className={cn(
                            'file',
                            drag && 'is-drag',
                            error && 'is-invalid',
                        )}
                        onDragEnter={() => setDrag(true)}
                        onDragLeave={() => setDrag(false)}
                    >
                        <input
                            className="file__input"
                            type="file"
                            accept={TYPES.join(',')}
                            aria-describedby="avatar-meta"
                            aria-invalid={error ? true : undefined}
                            disabled={progress !== null}
                            onChange={(e) => {
                                upload(e.target.files?.[0]);
                                e.target.value = '';
                            }}
                            onDrop={() => setDrag(false)}
                            data-test="avatar-input"
                        />
                        <span className="ico ico-accent" aria-hidden="true">
                            {progress !== null ? <Spinner /> : <ImageUp />}
                        </span>
                        <span className="file__body">
                            <span className="file__title">
                                {progress !== null
                                    ? t('settings.avatar.uploading', {
                                          percent: progress,
                                      })
                                    : t('settings.avatar.pick_title')}
                            </span>
                            <span className="file__meta" id="avatar-meta">
                                {t('settings.avatar.pick_meta')}
                            </span>
                        </span>
                        <span
                            className="btn btn-sm file__btn"
                            aria-hidden="true"
                        >
                            {t('settings.avatar.pick_button')}
                        </span>
                    </label>
                    <InputError message={error} />
                </div>
            </div>

            {auth.user.avatar && (
                <Button
                    type="button"
                    variant="ghost-danger"
                    className="w-fit"
                    onClick={remove}
                    data-test="avatar-remove"
                >
                    <Trash2 />
                    {t('settings.avatar.remove')}
                </Button>
            )}
        </section>
    );
}
