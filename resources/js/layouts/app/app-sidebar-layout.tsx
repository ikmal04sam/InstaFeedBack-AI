import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { MobileNavigation } from '@/components/mobile-navigation';
import { type BreadcrumbItem } from '@/types';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="student-workspace min-w-0">
                <a href="#workspace" className="bg-background sr-only focus:not-sr-only focus:p-3">
                    Skip to content
                </a>
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div id="workspace" tabIndex={-1} className="min-w-0 flex-1 outline-none">
                    {children}
                </div>
                <MobileNavigation />
            </AppContent>
        </AppShell>
    );
}
