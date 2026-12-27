import { Link } from '@inertiajs/react';

const logo = new URL('../../assets/logo.png', import.meta.url).href;

export function Brand() {
    return (
        <Link href={route('home')} className="inline-flex items-center gap-2 font-semibold tracking-tight">
            <img src={logo} alt="" className="h-8 w-10 shrink-0 object-contain" />
            <span className="whitespace-nowrap group-data-[collapsible=icon]:hidden">InstaFeedback AI</span>
        </Link>
    );
}
