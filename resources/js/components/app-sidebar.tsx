import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { ACCOUNT_GROUP, useNavGroups } from '@/hooks/use-nav-groups';
import { useT } from '@/lib/i18n';

export function AppSidebar() {
    // cài đặt tài khoản nằm trong menu ảnh đại diện ở góc phải; Ctrl+K vẫn tìm được
    const navGroups = useNavGroups().filter((g) => g.title !== ACCOUNT_GROUP);

    const t = useT();
    const { url } = usePage();
    const content = useRef<HTMLDivElement>(null);
    const path = url.split(/[?#]/)[0];

    // màn thấp (MacBook): mục đang mở nằm dưới mép thì cuộn thanh bên tới, không cuộn trang
    useEffect(() => {
        const box = content.current;
        const item = box?.querySelector('[aria-current="page"]');

        if (!box || !item) {
            return;
        }

        const view = box.getBoundingClientRect();
        const at = item.getBoundingClientRect();

        if (at.bottom > view.bottom || at.top < view.top) {
            box.scrollTop += at.top - view.top - (view.height - at.height) / 2;
        }
    }, [path]);

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="h-[var(--topbar-h)] flex-none justify-center px-3 py-0">
                <Link
                    // bấm logo là tải lại trang đang xem (người dùng yêu cầu 26-12-2026); fresh: leave-guard hỏi nếu đang nhập dở
                    href={url}
                    onClick={(e) => {
                        // Ctrl, Shift + bấm: để trình duyệt mở thẻ, cửa sổ mới
                        if (!e.ctrlKey && !e.metaKey && !e.shiftKey) {
                            e.preventDefault();
                            router.visit(url, { fresh: true });
                        }
                    }}
                    aria-label={t('nav.reload')}
                    data-tip={t('nav.reload')}
                    data-test="logo-reload"
                    className="brand text-[var(--sb-text)] no-underline group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
                >
                    <AppLogo />
                </Link>
            </SidebarHeader>

            <SidebarContent ref={content} className="px-1">
                <NavMain groups={navGroups} />
            </SidebarContent>
        </Sidebar>
    );
}
