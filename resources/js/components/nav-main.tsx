import { SidebarGroup, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ items = [] }: { items: NavItem[] }) {
    const { url } = usePage();
    const current = new URL(url, 'https://localhost');
    const section = current.searchParams.get('section');
    const activeUrl = section ? `${current.pathname}?section=${section}` : current.pathname;
    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarMenu>
                {items.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton className="max-md:min-h-12" asChild isActive={item.url === activeUrl}>
                            <Link href={item.url} aria-current={item.url === activeUrl ? 'page' : undefined} prefetch={item.url !== '/admin'}>
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
