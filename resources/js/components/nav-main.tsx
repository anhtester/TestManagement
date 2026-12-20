import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { toUrl } from '@/lib/utils';
import type { NavGroup } from '@/types';

export function NavMain({ groups }: { groups: NavGroup[] }) {
    const t = useT();
    const { isCurrentUrl, currentUrl } = useCurrentUrl();

    // Mục "Cài đặt" sáng cả khi ở trang con (/settings/...), trừ khi trang đó có mục riêng
    const exact = groups
        .flatMap((g) => g.items)
        .some((i) => isCurrentUrl(i.href));
    const isActive = (item: NavGroup['items'][number]) =>
        isCurrentUrl(item.href) ||
        (!exact && !!item.match && currentUrl.startsWith(item.match));

    return (
        <>
            {groups.map((group) => (
                <SidebarGroup key={group.title} className="py-1">
                    <SidebarGroupLabel>{t(group.title)}</SidebarGroupLabel>
                    <SidebarMenu className="gap-0.5">
                        {group.items.map((item) => {
                            const active = isActive(item);
                            const label = t(item.title);

                            return (
                                <SidebarMenuItem key={toUrl(item.href)}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={active}
                                        tooltip={{ children: label }}
                                    >
                                        <Link
                                            href={item.href}
                                            prefetch
                                            aria-current={
                                                active ? 'page' : undefined
                                            }
                                        >
                                            {item.icon && <item.icon />}
                                            <span>{label}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
