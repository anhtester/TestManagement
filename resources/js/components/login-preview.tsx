import { useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import AuthSimpleLayout from '@/layouts/auth/auth-simple-layout';
import { useT } from '@/lib/i18n';
import type { LoginLook } from '@/types';

/** Cỡ màn hình được vẽ rồi thu nhỏ: máy tính, điện thoại */
const SCREENS = [
    { id: 'desktop', width: 1280, height: 800 },
    { id: 'phone', width: 390, height: 800 },
] as const;
const THEMES = ['light', 'dark'] as const;

function Screen({
    look,
    width,
    height,
    theme,
    primary,
    accent,
}: {
    look: LoginLook;
    width: number;
    height: number;
    theme: string;
    primary: string;
    accent: string;
}) {
    const t = useT();
    const frame = useRef<HTMLDivElement>(null);
    const [scale, setScale] = useState(0);

    useEffect(() => {
        const el = frame.current;

        if (!el) {
            return;
        }

        const observer = new ResizeObserver(() =>
            setScale(el.clientWidth / width),
        );
        observer.observe(el);

        return () => observer.disconnect();
    }, [width]);

    return (
        <div
            ref={frame}
            className="auth-preview__frame"
            style={{ '--ratio': width / height } as CSSProperties}
        >
            <div
                className="auth-preview__page"
                data-theme={theme}
                data-primary={primary}
                data-accent={accent}
                style={{ width, height, transform: `scale(${scale})` }}
            >
                <AuthSimpleLayout
                    preview={look}
                    title={t('auth.login.title')}
                    description={t('auth.login.description')}
                >
                    <div className="grid gap-5">
                        {['auth.email', 'auth.password'].map((key) => (
                            <div className="grid gap-2" key={key}>
                                <span className="label">{t(key)}</span>
                                <span className="input block" />
                            </div>
                        ))}
                        <Button type="button" size="lg" className="w-full">
                            {t('auth.login.submit')}
                        </Button>
                    </div>
                </AuthSimpleLayout>
            </div>
        </div>
    );
}

/** Xem trước trang đăng nhập theo lựa chọn chưa lưu: dùng đúng khung của trang thật nên không bao giờ lệch */
export default function LoginPreview({
    look,
    primary,
    accent,
}: {
    look: LoginLook;
    /** Màu mặc định đang chọn trong form, không phải màu riêng của Admin */
    primary: string;
    accent: string;
}) {
    const t = useT();
    const { resolvedAppearance } = useAppearance();
    const [picked, setPicked] = useState<(typeof THEMES)[number] | null>(null);
    const theme = picked ?? resolvedAppearance;

    return (
        <div className="grid content-start gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <span className="label">
                    {t('admin.general.login_preview')}
                </span>
                <div
                    className="seg"
                    role="group"
                    aria-label={t('admin.general.login_preview')}
                >
                    {THEMES.map((value) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={theme === value}
                            onClick={() => setPicked(value)}
                            data-test={`login-preview-${value}`}
                        >
                            {t(`preferences.theme.${value}`)}
                        </button>
                    ))}
                </div>
            </div>
            <div
                className="auth-preview"
                aria-hidden="true"
                inert
                data-test="login-preview"
            >
                {SCREENS.map(({ id, width, height }) => (
                    <Screen
                        key={id}
                        look={look}
                        width={width}
                        height={height}
                        theme={theme}
                        primary={primary}
                        accent={accent}
                    />
                ))}
            </div>
        </div>
    );
}
