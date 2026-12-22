import { Minimize2 } from 'lucide-react';
import { useEffect } from 'react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { Button } from '@/components/ui/button';
import { useStored } from '@/hooks/use-stored';
import { useT } from '@/lib/i18n';
import type { AppLayoutProps } from '@/types';

/** Đang gõ chữ thì phím tắt không chạy */
function typing(target: EventTarget | null): boolean {
    const el = target as HTMLElement | null;

    return !!el?.closest('input, textarea, select, [contenteditable="true"]');
}

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const t = useT();
    // Toàn màn hình như Jira (người dùng yêu cầu 22-12-2026): ẩn menu trái và thanh trên cùng, nội dung rộng hết cửa sổ
    const [stored, setStored] = useStored('fullscreen');
    const full = stored === true;
    const toggle = () => setStored(full ? null : true);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (typing(e.target) || e.ctrlKey || e.metaKey || e.altKey) {
                return;
            }

            if (e.shiftKey && e.code === 'KeyZ') {
                e.preventDefault();
                setStored(full ? null : true);
            } else if (
                e.key === 'Escape' &&
                full &&
                !document.querySelector(
                    '[role="dialog"], [data-radix-popper-content-wrapper]',
                )
            ) {
                setStored(null);
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    return (
        <AppShell variant="sidebar">
            {!full && <AppSidebar />}
            <AppContent
                variant="sidebar"
                className="min-w-0 overflow-x-clip"
                data-fullscreen={full ? '' : undefined}
            >
                {full ? (
                    <Button
                        variant="outline"
                        size="sm"
                        className="fullscreen-exit"
                        data-tip="Shift+Z · Esc"
                        data-test="fullscreen-exit"
                        onClick={toggle}
                    >
                        <Minimize2 />
                        {t('nav.fullscreen_exit')}
                    </Button>
                ) : (
                    <AppSidebarHeader
                        breadcrumbs={breadcrumbs}
                        onFullscreen={toggle}
                    />
                )}
                {children}
            </AppContent>
        </AppShell>
    );
}
