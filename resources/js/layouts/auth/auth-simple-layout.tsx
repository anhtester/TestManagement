import { Link, usePage } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import BackButton from '@/components/back-button';
import BrandMark from '@/components/brand-mark';
import LanguageSwitch from '@/components/language-switch';
import ThemeToggle from '@/components/theme-toggle';
import { home } from '@/routes';
import type { AuthLayoutProps, LoginLook } from '@/types';

const PLAIN: LoginLook = {
    background: 'default',
    layout: 'center',
    text: '',
    image: null,
    image_split: null,
    image_dark: false,
};

/**
 * Khung trang đăng nhập / quên mật khẩu / 2FA / nhận lời mời theo UI Kit (.auth): logo, đổi ngôn ngữ + sáng tối, thẻ form.
 * Nền và bố cục do Admin chọn ở Quản trị → Cài đặt chung.
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
    back,
    wide,
    preview,
}: AuthLayoutProps) {
    const { loginLook, name } = usePage().props;
    const look = preview ?? loginLook ?? PLAIN;
    const Main = preview ? 'div' : 'main';
    const Title = preview ? 'p' : 'h1';
    // ảnh tự nói thay, không có câu giới thiệu thì không phủ chữ lên
    const intro = look.background !== 'image' || look.text !== '';

    return (
        <div className="auth-page">
            <div
                className={`auth auth--${look.background} auth--${look.layout}`}
            >
                <div className="auth__main">
                    <header className="auth__bar">
                        <Link
                            href={home()}
                            className="brand text-[var(--text)] no-underline"
                        >
                            <BrandMark />
                        </Link>
                        <div className="flex items-center gap-2">
                            <LanguageSwitch />
                            <ThemeToggle />
                        </div>
                    </header>

                    <Main className="auth__body">
                        <div
                            className={`card auth__card ${wide ? 'is-wide' : ''}`}
                        >
                            <div className="mb-6 flex items-start gap-3">
                                {back && <BackButton href={back} />}
                                <div className="grid min-w-0 gap-2">
                                    <Title className="auth__title">
                                        {title}
                                    </Title>
                                    {description && (
                                        <p className="muted">{description}</p>
                                    )}
                                </div>
                            </div>
                            {children}
                        </div>
                    </Main>
                </div>

                <div
                    className={`auth__art ${look.image_dark ? 'is-dark' : ''}`}
                    style={
                        look.background === 'image' && look.image
                            ? ({
                                  '--art': `url("${look.image}")`,
                                  '--art-split': `url("${look.image_split ?? look.image}")`,
                              } as CSSProperties)
                            : undefined
                    }
                >
                    {look.layout === 'split' && intro && (
                        <div className="auth__intro">
                            <p className="auth__name">{name}</p>
                            {look.text && (
                                <p className="auth__text">{look.text}</p>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
