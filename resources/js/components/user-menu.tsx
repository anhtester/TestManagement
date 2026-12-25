import { usePage } from '@inertiajs/react';
import { UserAvatar } from '@/components/user-avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useT } from '@/lib/i18n';

/** Tài khoản ở góc phải thanh trên cùng như Jira, không chiếm chỗ menu trái (người dùng yêu cầu 26-12-2026) */
export function UserMenu() {
    const t = useT();
    const { auth } = usePage().props;

    if (!auth.user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className="user-btn"
                aria-label={`${t('nav.group.account')}: ${auth.user.name}`}
                data-tip={auth.user.name}
                data-test="user-menu"
                data-tour="account"
            >
                <UserAvatar user={auth.user} className="size-full" />
            </DropdownMenuTrigger>
            <DropdownMenuContent
                className="w-max max-w-[calc(100vw-1rem)] min-w-[min(18rem,calc(100vw-1rem))]"
                align="end"
                sideOffset={8}
                collisionPadding={8}
            >
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
