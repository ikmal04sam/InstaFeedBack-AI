import { Brand } from '@/components/brand';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChartNoAxesCombined, FilePenLine, LayoutDashboard, LogIn } from 'lucide-react';

export default function HomePage() {
    const { auth } = usePage<SharedData>().props;
    const actions = [
        {
            icon: FilePenLine,
            title: auth.user ? 'Review a new essay' : 'Get your first review',
            description: 'Paste your essay and add the assignment prompt to see how well you answered it.',
            label: auth.user ? 'Start a review' : 'Create an account',
            href: auth.user ? route('dashboard', { section: 'essay-review' }) : route('register'),
        },
        {
            icon: ChartNoAxesCombined,
            title: 'Revisit past feedback',
            description: 'Read your saved reviews and compare scores across essays to track your progress.',
            label: auth.user ? 'View review history' : 'Log in to your dashboard',
            href: auth.user ? route('dashboard', { section: 'history' }) : route('login'),
        },
    ];

    return (
        <div className="writing-backdrop min-h-svh text-white">
            <Head title="AI essay feedback" />
            <header className="border-b border-white/10 bg-white/[0.025]">
                <nav className="mx-auto flex max-w-6xl items-center justify-between px-4 py-5 sm:px-8 sm:py-6 sm:text-xl">
                    <Brand />
                    <Link
                        href={auth.user ? route('dashboard') : route('login')}
                        className="inline-flex items-center gap-2 rounded-full border border-white/30 bg-black/15 px-4 py-2 text-sm font-medium transition hover:bg-white/15"
                    >
                        {auth.user ? <LayoutDashboard size={16} /> : <LogIn size={16} />}
                        {auth.user ? 'Dashboard' : 'Log in'}
                    </Link>
                </nav>
            </header>
            <main className="mx-auto max-w-6xl px-5 py-12 text-center sm:px-8 lg:py-[9vh]">
                <h1 className="text-4xl leading-[1.1] font-semibold tracking-tight text-balance sm:text-6xl lg:text-[5rem]">
                    What’s next for <br />
                    <span className="bg-linear-to-r from-white via-blue-100 to-blue-300 bg-clip-text text-transparent">your essay?</span>
                </h1>
                <p className="mx-auto mt-6 max-w-2xl text-base leading-relaxed text-balance text-slate-300 sm:text-lg">
                    Get AI feedback on your grammar, vocabulary and structure, with suggestions for your next draft.
                </p>
                <div className="mt-10 grid gap-5 md:grid-cols-2 lg:mt-14 lg:gap-7">
                    {actions.map(({ icon: Icon, title, description, label, href }, index) => (
                        <Link
                            key={title}
                            href={href}
                            className="group relative flex flex-col items-center overflow-hidden rounded-3xl border border-white/10 bg-linear-to-b from-white/[0.045] to-blue-950/30 px-6 py-8 transition hover:border-white/30 hover:bg-white/5 focus-visible:outline-2 focus-visible:outline-offset-4 sm:p-10"
                        >
                            <span
                                className={`absolute inset-x-1/4 top-0 h-px bg-linear-to-r from-transparent to-transparent ${index ? 'via-teal-300' : 'via-blue-400'}`}
                            />
                            <Icon aria-hidden className={index ? 'text-teal-300' : 'text-blue-400'} size={32} strokeWidth={1.6} />
                            <h2 className="mt-5 text-2xl font-semibold tracking-tight sm:text-3xl">{title}</h2>
                            <p className="mt-4 max-w-sm pb-7 leading-7 text-balance text-slate-300">{description}</p>
                            <span
                                className={`mt-auto inline-flex items-center gap-3 rounded-full px-6 py-3 font-semibold ${index ? 'bg-teal-300 text-slate-950' : 'bg-blue-600 text-white'}`}
                            >
                                {label}
                                <ArrowRight aria-hidden className="size-4 motion-safe:transition-transform motion-safe:group-hover:translate-x-1" />
                            </span>
                        </Link>
                    ))}
                </div>
            </main>
        </div>
    );
}
