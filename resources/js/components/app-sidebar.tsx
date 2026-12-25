import { Brand } from '@/components/brand';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { FileText, History, LayoutDashboard, ShieldCheck } from 'lucide-react';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutDashboard,
    },
    {
        title: 'AI Essay Review',
        url: '/dashboard?section=essay-review',
        icon: FileText,
    },
    {
        title: 'Review History',
        url: '/dashboard?section=history',
        icon: History,
    },
];

export function AppSidebar() {
    const admin = usePage<SharedData>().props.auth.user.is_admin;
    const items = admin ? [...mainNavItems, { title: 'Administration', url: '/admin', icon: ShieldCheck }] : mainNavItems;
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="items-start py-5">
                <Brand />
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
