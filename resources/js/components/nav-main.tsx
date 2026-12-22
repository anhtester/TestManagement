import { Link } from '@inertiajs/react';
import { NavProject } from '@/components/nav-project';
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
    // đang trong một dự án thì mục con (nav-project) sáng, mục Dự án chỉ là tiêu đề của nó
    const isActive = (item: NavGroup['items'][number]) =>
        isCurrentUrl(item.href) ||
        (!exact &&
            !!item.match &&
            item.match !== '/projects' &&
            currentUrl.startsWith(item.match));

    return (
        <>
            {groups.map((group) => (
                <SidebarGroup
                    key={group.title}
                    className="py-1"
                    data-tour={group.title}
                >
                    <SidebarGroupLabel>{t(group.title)}</SidebarGroupLabel>
                    <SidebarMenu className="gap-0.5">
                        {group.items.map((item) => {
                            const active = isActive(item);
                            const label = t(item.title);

                            return (
                                <SidebarMenuItem
                                    key={toUrl(item.href)}
                                    data-tour={item.title}
                                >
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
                                            <span className="group-data-[collapsible=icon]:sr-only">
                                                {label}
                                            </span>
                                        </Link>
                                    </SidebarMenuButton>
                                    {item.match === '/projects' && (
                                        <NavProject />
                                    )}
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
