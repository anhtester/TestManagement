import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import LanguageSwitch from '@/components/language-switch';
import ThemeToggle from '@/components/theme-toggle';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/**
 * Khung trang đăng nhập / đăng ký / quên mật khẩu theo UI Kit:
 * vạch thương hiệu 3px, logo, đổi ngôn ngữ + sáng tối, thẻ form ở giữa.
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="relative flex min-h-svh flex-col bg-[var(--bg)]">
            <div
                aria-hidden="true"
                className="h-[3px] w-full bg-[image:var(--grad-brand)]"
            />
            <header className="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-8">
                <Link href={home()} className="brand text-[var(--text)] no-underline">
                    <span className="brand-mark" aria-hidden="true">
                        <AppLogoIcon className="size-5" />
                    </span>
                    <span className="brand-name">TestManagement</span>
                </Link>
                <div className="flex items-center gap-2">
                    <LanguageSwitch />
                    <ThemeToggle />
                </div>
            </header>

            <main className="flex flex-1 items-start justify-center px-4 pt-6 pb-12 sm:pt-12">
                <div className="card w-full max-w-[460px] p-6 sm:p-8">
                    <div className="mb-6 grid gap-2">
                        <h1>{title}</h1>
                        {description && <p className="muted">{description}</p>}
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
