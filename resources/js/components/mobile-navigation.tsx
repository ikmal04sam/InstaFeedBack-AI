import { Link, usePage } from '@inertiajs/react';
import { ClipboardCheck, History, LayoutDashboard, PenLine } from 'lucide-react';

const links = [
    { label: 'Dashboard', href: '/dashboard', icon: LayoutDashboard },
    { label: 'Write', href: '/dashboard?section=essay-review', icon: PenLine },
    { label: 'History', href: '/dashboard?section=history', icon: History },
    { label: 'UAT', href: '/uat', icon: ClipboardCheck },
];

export function MobileNavigation() {
    const { url } = usePage();
    const current = new URL(url, 'https://localhost');
    const section = current.searchParams.get('section');
    const active = section ? current.pathname + '?section=' + section : current.pathname;

    return (
        <nav
            aria-label="Student shortcuts"
            className="mobile-shortcuts bg-background fixed inset-x-0 bottom-0 z-30 grid grid-cols-4 border-t p-1 md:hidden print:hidden"
        >
            {links.map(({ href, label, icon: Icon }) => (
                <Link
                    key={href}
                    href={href}
                    aria-current={active === href ? 'page' : undefined}
                    className="text-muted-foreground flex min-h-14 flex-col items-center justify-center gap-1 rounded-xl text-xs font-medium aria-[current=page]:bg-blue-50 aria-[current=page]:text-blue-800 dark:aria-[current=page]:bg-blue-950 dark:aria-[current=page]:text-blue-200"
                >
                    <Icon size={19} aria-hidden />
                    {label}
                </Link>
            ))}
        </nav>
    );
}
